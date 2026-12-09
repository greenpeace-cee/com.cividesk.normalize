<?php

use Civi\Api4\Address;
use Civi\Api4\Contact;
use Civi\Api4\Phone;

/**
 * API3 Contact.normalize and Contact.normalizerange.
 *
 * Not transactional: the queue that Contact.normalizerange runs locks its table,
 * which commits the open transaction.
 *
 * @group headless
 */
class CRM_Normalize_ApiTest extends CRM_Normalize_Test_NormalizeTestCase {

  private const LOG_FILE = 'normalize-api-test.csv';

  public function setUp(): void {
    $this->cleanUp();
    parent::setUp();
  }

  public function tearDown(): void {
    $this->cleanUp();
    parent::tearDown();
  }

  private function cleanUp(): void {
    CRM_Utils_Normalize::deleteLogFile(self::LOG_FILE);
    Contact::delete(FALSE)
      ->addWhere('source', '=', self::CONTACT_SOURCE)
      ->addWhere('is_deleted', 'IN', [TRUE, FALSE])
      ->setUseTrash(FALSE)
      ->execute();
    foreach (array_merge(array_keys(self::DEFAULT_SETTINGS), ['normalization_stats']) as $setting) {
      \Civi::settings()->revert($setting);
    }
  }

  public function testNormalizeReturnsNormalizedNames(): void {
    $result = civicrm_api3('Contact', 'normalize', [
      'values' => [
        ['contact_type' => 'Individual', 'first_name' => 'jean-pierre', 'last_name' => 'DE castignac'],
        ['contact_type' => 'Organization', 'organization_name' => 'acme inc.'],
      ],
    ]);
    $this->assertSame([
      ['contact_type' => 'Individual', 'first_name' => 'Jean-Pierre', 'last_name' => 'de Castignac'],
      ['contact_type' => 'Organization', 'organization_name' => 'Acme Inc.'],
    ], $result['values']);
  }

  /**
   * A contact whose name, phone and address were saved before normalization
   * was configured.
   *
   * @return int[]
   *   Contact, phone and address ID
   */
  private function createUnnormalizedContact(): array {
    $this->setSettings(['contact_FullFirst' => '0', 'phone_normalize' => '0', 'phone_IntlPrefix' => '0', 'address_Zip' => '0']);
    $contactId = $this->createIndividual(['first_name' => 'anna', 'last_name' => 'von huber']);
    $phoneId = (int) civicrm_api3('Phone', 'create', ['contact_id' => $contactId, 'phone' => '0664 1234567', 'phone_type_id' => 'Mobile'])['id'];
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

  public function testNormalizeRange(): void {
    [$contactId, $phoneId, $addressId] = $this->createUnnormalizedContact();
    $untouchedId = $this->createIndividual();
    CRM_Core_DAO::executeQuery("UPDATE civicrm_contact SET first_name = 'lisa' WHERE id = %1", [1 => [$untouchedId, 'Integer']]);

    civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => $contactId,
      'to_contact_id' => $contactId,
      'batch_size' => 10,
    ]);

    $contact = Contact::get(FALSE)->addWhere('id', '=', $contactId)->execute()->single();
    $this->assertSame('Anna', $contact['first_name']);
    $this->assertSame('von Huber', $contact['last_name']);
    $this->assertSame('+43 664 1234567', Phone::get(FALSE)->addWhere('id', '=', $phoneId)->execute()->single()['phone']);
    $this->assertSame('WIEN', Address::get(FALSE)->addWhere('id', '=', $addressId)->execute()->single()['city']);
    $this->assertSame('lisa', Contact::get(FALSE)->addWhere('id', '=', $untouchedId)->execute()->single()['first_name']);
    $this->assertEquals(['contact' => 1, 'phone' => 1, 'address' => 1], CRM_Utils_Normalize::getSettings('normalization_stats'));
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

    civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => min($ids),
      'to_contact_id' => max($ids),
      'batch_size' => $batchSize,
    ]);

    $names = Contact::get(FALSE)->addWhere('id', 'IN', $ids)->addOrderBy('id')->execute()->column('first_name');
    $this->assertSame(['Anna', 'Berta', 'Clara'], $names);
    $this->assertEquals(['contact' => 3, 'phone' => 0, 'address' => 0], CRM_Utils_Normalize::getSettings('normalization_stats'));
  }

  public function testNormalizeRangeDryRunWithLog(): void {
    [$contactId, $phoneId, $addressId] = $this->createUnnormalizedContact();

    civicrm_api3('Contact', 'normalizerange', [
      'from_contact_id' => $contactId,
      'to_contact_id' => $contactId + 2,
      'batch_size' => 2,
      'dry_run' => 1,
      'log_file' => self::LOG_FILE,
    ]);

    $this->assertSame('anna', Contact::get(FALSE)->addWhere('id', '=', $contactId)->execute()->single()['first_name']);
    $this->assertSame('0664 1234567', Phone::get(FALSE)->addWhere('id', '=', $phoneId)->execute()->single()['phone']);
    $this->assertSame('wien', Address::get(FALSE)->addWhere('id', '=', $addressId)->execute()->single()['city']);
    $this->assertEquals(['contact' => 1, 'phone' => 1, 'address' => 1], CRM_Utils_Normalize::getSettings('normalization_stats'));
    $this->assertTrue(CRM_Utils_Normalize::logFileExists(self::LOG_FILE));
    $this->assertSame([
      "$contactId,name,first_name,anna,Anna,last_name,von huber,von Huber",
      "$contactId,phone,phone,0664 1234567,+43 664 1234567",
      "$contactId,address,city,wien,WIEN",
    ], file(CRM_Core_Config::singleton()->configAndLogDir . '/' . self::LOG_FILE, FILE_IGNORE_NEW_LINES));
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
