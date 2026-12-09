<?php

use Civi\Api4\Address;
use Civi\Api4\Contact;
use Civi\Api4\Phone;
use Civi\Core\Event\PreEvent;
use Civi\Test\TransactionalInterface;

/**
 * Normalization of contacts, phones and addresses when they are saved
 * (hook_civicrm_pre).
 *
 * @group headless
 */
class CRM_Normalize_HookTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  /**
   * Listeners added by a test, removed in tearDown()
   *
   * @var callable[]
   */
  private $listeners = [];

  public function tearDown(): void {
    foreach ($this->listeners as $listener) {
      \Civi::dispatcher()->removeListener('hook_civicrm_pre', $listener);
    }
    parent::tearDown();
  }

  public function testIndividualNamesApi3(): void {
    $id = $this->createIndividual(['first_name' => 'jean-pierre', 'middle_name' => 'maria', 'last_name' => 'DE castignac']);
    $contact = civicrm_api3('Contact', 'getsingle', ['id' => $id, 'return' => ['first_name', 'middle_name', 'last_name']]);
    $this->assertSame('Jean-Pierre', $contact['first_name']);
    $this->assertSame('Maria', $contact['middle_name']);
    $this->assertSame('de Castignac', $contact['last_name']);

    civicrm_api3('Contact', 'create', ['id' => $id, 'last_name' => "o'brien"]);
    $this->assertSame("O'Brien", civicrm_api3('Contact', 'getvalue', ['id' => $id, 'return' => 'last_name']));
  }

  /**
   * Updates of an individual's names get the rules for individuals, also when
   * they don't pass the contact type.
   */
  public function testIndividualNameUpdateApi4(): void {
    $id = $this->createIndividual();
    Contact::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('last_name', 'VON DER LEYEN')
      ->execute();
    $this->assertSame('von der Leyen', Contact::get(FALSE)->addWhere('id', '=', $id)->execute()->single()['last_name']);
  }

  public function testOrganizationNameApi4(): void {
    $id = Contact::create(FALSE)
      ->addValue('contact_type', 'Organization')
      ->addValue('organization_name', 'frank and sons moving co')
      ->execute()->single()['id'];
    Contact::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('nick_name', 'frank and sons')
      ->execute();
    $contact = Contact::get(FALSE)
      ->addSelect('organization_name', 'nick_name')
      ->addWhere('id', '=', $id)
      ->execute()->single();
    $this->assertSame('Frank and Sons Moving Co.', $contact['organization_name']);
    $this->assertSame('Frank and Sons', $contact['nick_name']);
  }

  public function testHouseholdName(): void {
    $id = (int) civicrm_api3('Contact', 'create', ['contact_type' => 'Household', 'household_name' => 'familie huber'])['id'];
    $this->assertSame('Familie Huber', civicrm_api3('Contact', 'getvalue', ['id' => $id, 'return' => 'household_name']));
  }

  public function testPhoneApi3(): void {
    $contactId = $this->createIndividual();
    $id = civicrm_api3('Phone', 'create', [
      'contact_id' => $contactId,
      'phone' => '0664 1234567',
      'phone_type_id' => 'Phone',
      'location_type_id' => 'Home',
    ])['id'];
    $phone = civicrm_api3('Phone', 'getsingle', ['id' => $id]);
    $this->assertSame('+43 664 1234567', $phone['phone']);
    $this->assertEquals(2, $phone['phone_type_id']);
    $this->assertSame('436641234567', $phone['phone_numeric']);
  }

  public function testPhoneApi4(): void {
    $contactId = $this->createIndividual();
    $id = Phone::create(FALSE)
      ->addValue('contact_id', $contactId)
      ->addValue('phone', '01 5321234')
      ->addValue('phone_type_id:name', 'Mobile')
      ->execute()->single()['id'];
    $phone = Phone::get(FALSE)->addWhere('id', '=', $id)->execute()->single();
    $this->assertSame('+43 1 5321234', $phone['phone']);
    $this->assertEquals(1, $phone['phone_type_id']);
  }

  /**
   * Updates without a phone type, or without a number.
   */
  public function testPhoneUpdates(): void {
    $contactId = $this->createIndividual();
    $id = civicrm_api3('Phone', 'create', ['contact_id' => $contactId, 'phone' => '0664 1234567', 'phone_type_id' => 'Fax'])['id'];

    Phone::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('is_primary', TRUE)
      ->execute();
    $phone = Phone::get(FALSE)->addWhere('id', '=', $id)->execute()->single();
    $this->assertSame('+43 664 1234567', $phone['phone']);
    $this->assertEquals(2, $phone['phone_type_id']);

    Phone::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('phone', '0049 30 1234567')
      ->execute();
    $phone = Phone::get(FALSE)->addWhere('id', '=', $id)->execute()->single();
    $this->assertSame('+49 30 1234567', $phone['phone']);
    $this->assertEquals(1, $phone['phone_type_id']);

    // A number that can be a landline or a mobile keeps the stored type
    $id = civicrm_api3('Phone', 'create', ['contact_id' => $contactId, 'phone' => '+1 202 555 0100', 'phone_type_id' => 'Mobile'])['id'];
    Phone::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('phone', '+1 202 555 0199')
      ->execute();
    $this->assertEquals(2, Phone::get(FALSE)->addWhere('id', '=', $id)->execute()->single()['phone_type_id']);
  }

  public function testInvalidPhoneIsSavedAsEntered(): void {
    $contactId = $this->createIndividual();
    $id = civicrm_api3('Phone', 'create', [
      'contact_id' => $contactId,
      'phone' => '0664',
      'phone_type_id' => 'Phone',
    ])['id'];
    $phone = civicrm_api3('Phone', 'getsingle', ['id' => $id]);
    $this->assertSame('0664', $phone['phone']);
    $this->assertEquals(1, $phone['phone_type_id']);
  }

  public function testPhoneCanBeDeleted(): void {
    $contactId = $this->createIndividual();
    $id = civicrm_api3('Phone', 'create', ['contact_id' => $contactId, 'phone' => '0664 1234567', 'phone_type_id' => 'Mobile'])['id'];
    Phone::delete(FALSE)->addWhere('id', '=', $id)->execute();
    $this->assertCount(0, Phone::get(FALSE)->addWhere('id', '=', $id)->execute());
  }

  /**
   * Deletes are left alone, whatever the parameters contain.
   */
  public function testDeleteIsNotNormalized(): void {
    $this->setSettings(['address_CityCaps' => '1']);
    $records = [
      'Individual' => ['id' => 1, 'contact_type' => 'Individual', 'first_name' => 'anna'],
      'Phone' => ['id' => 1, 'phone' => '0664 1234567', 'phone_type_id' => 1],
      'Address' => ['id' => 1, 'city' => 'wien'],
    ];
    foreach ($records as $entity => $params) {
      $original = $params;
      CRM_Utils_Hook::pre('delete', $entity, 1, $params);
      $this->assertSame($original, $params, $entity);
    }
  }

  /**
   * Listeners at the default priority and functional hook_civicrm_pre
   * implementations (priority -100) get the normalized values, whatever the
   * order of the extensions.
   */
  public function testOtherPreListenersSeeNormalizedValues(): void {
    $seen = [];
    foreach ([0, -100] as $priority) {
      $listener = function (PreEvent $event) use (&$seen, $priority) {
        if ($event->entity === 'Individual') {
          $seen[$priority] = $event->params['first_name'] ?? NULL;
        }
      };
      $this->listeners[] = $listener;
      \Civi::dispatcher()->addListener('hook_civicrm_pre', $listener, $priority);
    }
    $this->createIndividual(['first_name' => 'anna']);
    $this->assertSame([0 => 'Anna', -100 => 'Anna'], $seen);
  }

  public function testAddressWithInvalidPostalCode(): void {
    $contactId = $this->createIndividual();
    $this->popStatusMessages();
    $id = civicrm_api3('Address', 'create', [
      'contact_id' => $contactId,
      'location_type_id' => 'Home',
      'street_address' => 'hauptstraße 1',
      'city' => 'wien',
      'postal_code' => '1234',
      'country_id' => self::AUSTRIA,
    ])['id'];
    $this->assertSame(['Invalid Zip Code format 1234'], $this->popStatusMessages());
    $address = civicrm_api3('Address', 'getsingle', ['id' => $id]);
    $this->assertSame('1234', $address['postal_code']);
    $this->assertSame('hauptstraße 1', $address['street_address']);
    $this->assertSame('wien', $address['city']);
  }

  public function testAddressCapsApi4(): void {
    $this->setSettings(['address_CityCaps' => '1', 'address_StreetCaps' => '2']);
    $contactId = $this->createIndividual();
    $id = Address::create(FALSE)
      ->addValue('contact_id', $contactId)
      ->addValue('street_address', 'main st ne 5')
      ->addValue('supplemental_address_1', 'top 3')
      ->addValue('city', 'new york')
      ->execute()->single()['id'];
    $address = Address::get(FALSE)->addWhere('id', '=', $id)->execute()->single();
    $this->assertSame('Main St NE 5', $address['street_address']);
    $this->assertSame('Top 3', $address['supplemental_address_1']);
    $this->assertSame('NEW YORK', $address['city']);
  }

  public function testAddressUpdateKeepsStreetLines(): void {
    $this->setSettings(['address_StreetCaps' => '2']);
    $contactId = $this->createIndividual();
    $id = Address::create(FALSE)
      ->addValue('contact_id', $contactId)
      ->addValue('street_address', 'main st 1')
      ->addValue('supplemental_address_1', 'top 3')
      ->addValue('city', 'Wien')
      ->execute()->single()['id'];
    Address::update(FALSE)
      ->addWhere('id', '=', $id)
      ->addValue('city', 'Graz')
      ->execute();
    $address = Address::get(FALSE)->addWhere('id', '=', $id)->execute()->single();
    $this->assertSame('Main St 1', $address['street_address']);
    $this->assertSame('Top 3', $address['supplemental_address_1']);
    $this->assertSame('Graz', $address['city']);
  }

  /**
   * Forms and profiles save contacts with their phones and addresses in one
   * call.
   */
  public function testContactWithLocationBlocks(): void {
    $this->popStatusMessages();
    $home = CRM_Core_PseudoConstant::getKey('CRM_Core_BAO_Address', 'location_type_id', 'Home');
    $params = [
      'contact_type' => 'Individual',
      'first_name' => 'anna',
      'last_name' => 'huber',
      'phone' => [
        1 => ['phone' => '0664 1234567', 'phone_type_id' => 1, 'location_type_id' => $home, 'is_primary' => 1],
      ],
      'address' => [
        1 => ['street_address' => 'Hauptstraße 1', 'postal_code' => '1234', 'country_id' => self::AUSTRIA, 'location_type_id' => $home, 'is_primary' => 1],
      ],
    ];
    $contact = CRM_Contact_BAO_Contact::create($params);
    $this->assertSame('Anna', civicrm_api3('Contact', 'getvalue', ['id' => $contact->id, 'return' => 'first_name']));
    $phone = civicrm_api3('Phone', 'getsingle', ['contact_id' => $contact->id]);
    $this->assertSame('+43 664 1234567', $phone['phone']);
    $this->assertEquals(2, $phone['phone_type_id']);
    $this->assertContains('Invalid Zip Code format 1234', $this->popStatusMessages());
  }

}
