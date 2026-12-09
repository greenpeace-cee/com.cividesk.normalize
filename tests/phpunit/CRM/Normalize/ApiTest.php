<?php

use Civi\Api4\Address;
use Civi\Api4\Contact;
use Civi\Api4\Phone;
use Civi\Test\TransactionalInterface;

/**
 * API3 Contact.normalizerange.
 *
 * @group headless
 */
class CRM_Normalize_ApiTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  /**
   * A contact whose name, phone and address were saved before normalization
   * was configured.
   *
   * @return int[]
   *   Contact, phone and address ID
   */
  private function createUnnormalizedContact(array $phone = []): array {
    $this->setSettings(['contact_FullFirst' => '0', 'phone_normalize' => '0', 'phone_IntlPrefix' => '0', 'address_Zip' => '0']);
    $contactId = $this->createIndividual(['first_name' => 'anna', 'last_name' => 'von huber']);
    $phoneId = (int) civicrm_api3('Phone', 'create', $phone + ['contact_id' => $contactId, 'phone' => '0664 1234567', 'phone_type_id' => 'Mobile'])['id'];
    $addressId = (int) civicrm_api3('Address', 'create', [
      'contact_id' => $contactId,
      'location_type_id' => 'Home',
      'street_address' => 'hauptstraße 1',
      'city' => 'wien',
      'postal_code' => '1010',
      'country_id' => self::AUSTRIA,
    ])['id'];
    $this->setSettings(array_merge(self::DEFAULT_SETTINGS, ['address_CityCaps' => '1']));
    return [$contactId, $phoneId, $addressId];
  }

  /**
   * The changes the contact from createUnnormalizedContact() gets.
   */
  private static function expectedChanges(int $contactId, int $phoneId, int $addressId): array {
    return [
      ['contact_id' => $contactId, 'entity' => 'Contact', 'id' => $contactId, 'field' => 'first_name', 'old' => 'anna', 'new' => 'Anna'],
      ['contact_id' => $contactId, 'entity' => 'Contact', 'id' => $contactId, 'field' => 'last_name', 'old' => 'von huber', 'new' => 'von Huber'],
      ['contact_id' => $contactId, 'entity' => 'Phone', 'id' => $phoneId, 'field' => 'phone', 'old' => '0664 1234567', 'new' => '+43 664 1234567'],
      ['contact_id' => $contactId, 'entity' => 'Address', 'id' => $addressId, 'field' => 'city', 'old' => 'wien', 'new' => 'WIEN'],
    ];
  }

  public function testNormalizeRange(): void {
    [$contactId, $phoneId, $addressId] = $this->createUnnormalizedContact();
    $untouchedId = $this->createIndividual();
    CRM_Core_DAO::executeQuery("UPDATE civicrm_contact SET first_name = 'lisa' WHERE id = %1", [1 => [$untouchedId, 'Integer']]);

    $result = civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => $contactId,
      'to_contact_id' => $contactId,
      'batch_size' => 10,
    ]);

    $this->assertSame(self::expectedChanges($contactId, $phoneId, $addressId), $result['values']);
    $contact = Contact::get(FALSE)->addWhere('id', '=', $contactId)->execute()->single();
    $this->assertSame('Anna', $contact['first_name']);
    $this->assertSame('von Huber', $contact['last_name']);
    $this->assertSame('+43 664 1234567', Phone::get(FALSE)->addWhere('id', '=', $phoneId)->execute()->single()['phone']);
    $this->assertSame('WIEN', Address::get(FALSE)->addWhere('id', '=', $addressId)->execute()->single()['city']);
    $this->assertSame('lisa', Contact::get(FALSE)->addWhere('id', '=', $untouchedId)->execute()->single()['first_name']);
  }

  public function testNormalizeRangeDryRun(): void {
    [$contactId, $phoneId, $addressId] = $this->createUnnormalizedContact();

    $result = civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => $contactId,
      'to_contact_id' => $contactId + 2,
      'batch_size' => 2,
      'dry_run' => 1,
    ]);

    $this->assertSame(self::expectedChanges($contactId, $phoneId, $addressId), $result['values']);
    $this->assertSame('anna', Contact::get(FALSE)->addWhere('id', '=', $contactId)->execute()->single()['first_name']);
    $this->assertSame('0664 1234567', Phone::get(FALSE)->addWhere('id', '=', $phoneId)->execute()->single()['phone']);
    $this->assertSame('wien', Address::get(FALSE)->addWhere('id', '=', $addressId)->execute()->single()['city']);
  }

  public static function batchSizeProvider(): array {
    return [
      'whole number' => [2],
      'fraction' => ['2.5'],
    ];
  }

  /**
   * @dataProvider batchSizeProvider
   */
  public function testNormalizeRangeInBatches($batchSize): void {
    $this->setSettings(['contact_FullFirst' => '0']);
    $ids = [];
    foreach (['anna', 'berta', 'clara'] as $name) {
      $ids[] = $this->createIndividual(['first_name' => $name]);
    }
    $this->setSettings(['contact_FullFirst' => '1']);

    $result = civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => min($ids),
      'to_contact_id' => max($ids),
      'batch_size' => $batchSize,
    ]);

    $names = Contact::get(FALSE)->addWhere('id', 'IN', $ids)->addOrderBy('id')->execute()->column('first_name');
    $this->assertSame(['Anna', 'Berta', 'Clara'], $names);
    $this->assertSame($ids, array_column($result['values'], 'id'));
  }

  /**
   * Runs from cron or cv have no logged-in user. Values are saved as they are
   * stored, not HTML-escaped.
   */
  public function testNormalizeRangeWithoutUser(): void {
    [$contactId, $phoneId] = $this->createUnnormalizedContact(['phone_ext' => 'a&b']);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [];

    civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => $contactId,
      'to_contact_id' => $contactId,
      'batch_size' => 1,
      'check_permissions' => 0,
    ]);

    $phone = Phone::get(FALSE)->addWhere('id', '=', $phoneId)->execute()->single();
    $this->assertSame('+43 664 1234567', $phone['phone']);
    $this->assertSame('a&b', $phone['phone_ext']);
  }

  /**
   * Shared addresses change with their master address. Saving the shared copy,
   * as a user who can't edit the master's contact, would stop the sharing.
   */
  public function testNormalizeRangeKeepsSharedAddresses(): void {
    [$contactId, , $masterId] = $this->createUnnormalizedContact();
    $sharingId = $this->createIndividual();
    $this->setSettings(['address_CityCaps' => '0']);
    $sharedId = (int) civicrm_api3('Address', 'create', ['contact_id' => $sharingId, 'location_type_id' => 'Home', 'master_id' => $masterId])['id'];
    $this->setSettings(['address_CityCaps' => '1']);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = [];

    $result = civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => $sharingId,
      'to_contact_id' => $sharingId,
      'batch_size' => 1,
      'check_permissions' => 0,
    ]);

    $this->assertSame([], $result['values']);
    $this->assertEquals($masterId, Address::get(FALSE)->addWhere('id', '=', $sharedId)->execute()->single()['master_id']);

    civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => $contactId,
      'to_contact_id' => $sharingId,
      'batch_size' => 10,
      'check_permissions' => 0,
    ]);
    $shared = Address::get(FALSE)->addWhere('id', '=', $sharedId)->execute()->single();
    $this->assertEquals($masterId, $shared['master_id']);
    $this->assertSame('WIEN', $shared['city']);
  }

  /**
   * Only the changed fields are saved, so a geocoder would only get those.
   */
  public function testNormalizeRangeDoesNotGeocode(): void {
    [$contactId] = $this->createUnnormalizedContact();
    CRM_Normalize_Test_RecordingGeocoder::$addresses = [];
    \Civi::settings()->set('geoProvider', CRM_Normalize_Test_RecordingGeocoder::class);
    CRM_Utils_GeocodeProvider::reset();
    try {
      civicrm_api3('Contact', 'normalizerange', ['from_contact_id' => $contactId, 'to_contact_id' => $contactId, 'batch_size' => 1]);
    }
    finally {
      CRM_Utils_GeocodeProvider::reset();
    }
    $this->assertSame([], CRM_Normalize_Test_RecordingGeocoder::$addresses);
  }

  /**
   * The error result lists the changes saved before the error.
   */
  public function testNormalizeRangeError(): void {
    [$firstId] = $this->createUnnormalizedContact();
    [$secondId] = $this->createUnnormalizedContact();
    $listener = function (\Civi\Core\Event\PreEvent $event) use ($secondId) {
      if ($event->action === 'edit' && $event->entity === 'Individual' && $event->id == $secondId) {
        throw new CRM_Core_Exception('Test error', 'test_code');
      }
    };
    \Civi::dispatcher()->addListener('hook_civicrm_pre', $listener);
    try {
      civicrm_api3('Contact', 'normalizerange', ['from_contact_id' => $firstId, 'to_contact_id' => $secondId, 'batch_size' => 1]);
      $this->fail('Contact.normalizerange should fail');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertSame('Test error', $e->getMessage());
      $this->assertSame('test_code', $e->getErrorCode());
      $this->assertSame([$firstId], array_unique(array_column($e->getExtraParams()['values'], 'contact_id')));
      $this->assertCount(4, $e->getExtraParams()['values']);
    }
    finally {
      \Civi::dispatcher()->removeListener('hook_civicrm_pre', $listener);
    }
    $this->assertSame('Anna', Contact::get(FALSE)->addWhere('id', '=', $firstId)->execute()->single()['first_name']);
  }

  public function testNormalizeRangeRejectsReversedRange(): void {
    $this->expectException(CRM_Core_Exception::class);
    $this->expectExceptionMessage("To Contact Id can't be less than From Contact Id!");
    civicrm_api3('Contact', 'normalizerange', ['from_contact_id' => 2, 'to_contact_id' => 1, 'batch_size' => 1]);
  }

  public function testNormalizeRangeNeedsAdministerCiviCRM(): void {
    [$contactId] = $this->createUnnormalizedContact();
    $params = ['from_contact_id' => $contactId, 'to_contact_id' => $contactId, 'batch_size' => 1, 'check_permissions' => 1];

    $this->logIn(['access CiviCRM', 'view all contacts', 'edit all contacts']);
    try {
      civicrm_api3('Contact', 'normalizerange', $params);
      $this->fail('Contact.normalizerange should need administer CiviCRM');
    }
    catch (CRM_Core_Exception $e) {
      $this->assertStringContainsString('administer CiviCRM', $e->getMessage());
    }
    $this->assertSame('anna', Contact::get(FALSE)->addWhere('id', '=', $contactId)->execute()->single()['first_name']);

    $this->logIn(['access CiviCRM', 'administer CiviCRM']);
    civicrm_api3('Contact', 'normalizerange', $params);
    $this->assertSame('Anna', Contact::get(FALSE)->addWhere('id', '=', $contactId)->execute()->single()['first_name']);
  }

}
