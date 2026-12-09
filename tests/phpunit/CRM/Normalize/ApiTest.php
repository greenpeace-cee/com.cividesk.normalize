<?php

use Civi\Api4\Contact;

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

  public function testNormalizeRangeRejectsReversedRange(): void {
    $this->expectException(CRM_Core_Exception::class);
    $this->expectExceptionMessage("To Contact Id can't be less than From Contact Id!");
    civicrm_api3('Contact', 'normalizerange', ['from_contact_id' => 2, 'to_contact_id' => 1, 'batch_size' => 1]);
  }

}
