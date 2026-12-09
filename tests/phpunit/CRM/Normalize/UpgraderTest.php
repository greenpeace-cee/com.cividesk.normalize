<?php

use Civi\Test\TransactionalInterface;

/**
 * Upgrade steps.
 *
 * @group headless
 */
class CRM_Normalize_UpgraderTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  /**
   * The old settings form stored "no change" as the letter "O", and kept
   * statistics in an undeclared setting.
   */
  public function testUpgrade2000(): void {
    $this->setSettings(['address_StreetCaps' => 'O', 'address_CityCaps' => 'O']);
    CRM_Core_DAO::executeQuery("INSERT INTO civicrm_setting (name, value, domain_id, is_domain) VALUES ('normalization_stats', %1, 1, 1)", [
      1 => [serialize(['contact' => 1, 'phone' => 0, 'address' => 0]), 'String'],
    ]);

    $this->runUpgrade2000();

    $this->assertSame(0, \Civi::settings()->get('address_StreetCaps'));
    $this->assertSame(0, \Civi::settings()->get('address_CityCaps'));
    $this->assertSame(0, (int) CRM_Core_DAO::singleValueQuery("SELECT COUNT(*) FROM civicrm_setting WHERE name = 'normalization_stats'"));
  }

  public function testUpgrade2000KeepsOtherOptions(): void {
    $this->setSettings(['address_StreetCaps' => '2', 'address_CityCaps' => 1]);

    $this->runUpgrade2000();

    $this->assertEquals(2, \Civi::settings()->get('address_StreetCaps'));
    $this->assertEquals(1, \Civi::settings()->get('address_CityCaps'));
  }

  private function runUpgrade2000(): void {
    $upgrader = CRM_Extension_System::singleton()->getMapper()->getUpgrader('com.cividesk.normalize');
    $this->assertTrue($upgrader->upgrade_2000());
    \Civi::service('settings_manager')->flush();
  }

}
