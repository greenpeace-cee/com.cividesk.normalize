<?php

use Civi\Test\HeadlessInterface;

/**
 * Base class for headless normalize tests.
 *
 * Every test starts with the settings below and Austria as the default
 * country. Contacts created with createIndividual() have the source
 * CONTACT_SOURCE.
 *
 * @group headless
 */
abstract class CRM_Normalize_Test_NormalizeTestCase extends \PHPUnit\Framework\TestCase implements HeadlessInterface {

  /**
   * Settings as the settings form stores them: checkboxes as '1', and the
   * letter 'O' for "no format" of the city and street options.
   */
  protected const DEFAULT_SETTINGS = [
    'contact_FullFirst' => '1',
    'contact_OrgCaps' => 0,
    'phone_normalize' => '1',
    'phone_IntlPrefix' => '1',
    'address_CityCaps' => 'O',
    'address_StreetCaps' => 'O',
    'address_Zip' => '1',
  ];

  protected const AUSTRIA = 1014;

  protected const GERMANY = 1082;

  protected const SWITZERLAND = 1205;

  protected const CONTACT_SOURCE = 'normalize test';

  public function setUpHeadless() {
    return \Civi\Test::headless()
      ->installMe(__DIR__)
      // CRM_Core_BAO_Country::defaultContactCountry() caches the first
      // country it finds for the whole process (5.69), so the default country
      // is part of the test database.
      ->callback(function () {
        \Civi::settings()->set('defaultContactCountry', self::AUSTRIA);
      }, 'defaultContactCountry-' . self::AUSTRIA)
      ->apply();
  }

  /**
   * $_GET, $_POST, $_REQUEST and $_SERVER before the test.
   *
   * @var array
   */
  private $superglobals;

  public function setUp(): void {
    parent::setUp();
    $this->superglobals = [$_GET, $_POST, $_REQUEST, $_SERVER];
    $this->setSettings(self::DEFAULT_SETTINGS);
  }

  public function tearDown(): void {
    if ($this->superglobals !== NULL) {
      [$_GET, $_POST, $_REQUEST, $_SERVER] = $this->superglobals;
    }
    unset($_SESSION['queueRunners']);
    CRM_Core_Session::singleton()->getStatus(TRUE);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = NULL;
    CRM_Core_Session::singleton()->set('userID', NULL);
    parent::tearDown();
  }

  /**
   * Store settings and drop the normalizer singleton, which reads them once.
   */
  protected function setSettings(array $settings): void {
    foreach ($settings as $name => $value) {
      \Civi::settings()->set($name, $value);
    }
    $reset = function () {
      self::$_singleton = NULL;
    };
    \Closure::bind($reset, NULL, CRM_Utils_Normalize::class)();
  }

  /**
   * Status messages set since the last call.
   *
   * @return string[]
   */
  protected function popStatusMessages(): array {
    return array_column(CRM_Core_Session::singleton()->getStatus(TRUE) ?: [], 'text');
  }

  protected function createIndividual(array $params = []): int {
    return (int) civicrm_api3('Contact', 'create', $params + [
      'contact_type' => 'Individual',
      'first_name' => 'Anna',
      'last_name' => 'Huber',
      'source' => self::CONTACT_SOURCE,
    ])['id'];
  }

  /**
   * Logs in a new contact with the given permissions.
   */
  protected function logIn(array $permissions): void {
    $contactId = $this->createIndividual(['first_name' => 'User', 'last_name' => implode(', ', $permissions)]);
    CRM_Core_Session::singleton()->set('userID', $contactId);
    CRM_Core_Config::singleton()->userPermissionClass->permissions = $permissions;
  }

}
