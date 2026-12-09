<?php

use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;
use Civi\Test\TransactionalInterface;

/**
 * The settings form civicrm/admin/setting/normalize and its menu item.
 *
 * @group headless
 */
class CRM_Normalize_SettingsFormTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  use FormTrait;

  private const PATH = 'civicrm/admin/setting/normalize';

  private const LOG_FILE = 'normalise_contacts.csv';

  public function tearDown(): void {
    CRM_Utils_Normalize::deleteLogFile(self::LOG_FILE);
    parent::tearDown();
  }

  public function testPage(): void {
    $this->logIn(['access CiviCRM', 'administer CiviCRM']);
    $html = $this->renderPage();

    foreach (['contact_FullFirst', 'phone_normalize', 'phone_IntlPrefix', 'address_Zip'] as $checked) {
      $this->assertMatchesRegularExpression('/<input[^>]+name="' . $checked . '"[^>]+checked/', $html, $checked);
    }
    $this->assertDoesNotMatchRegularExpression('/<input[^>]+name="contact_OrgCaps"[^>]+checked/', $html);
    foreach (['address_CityCaps', 'address_StreetCaps'] as $radio) {
      $this->assertMatchesRegularExpression('/<input[^>]+value="O"[^>]+name="' . $radio . '"[^>]+checked/', $html, $radio);
    }
    $this->assertStringContainsString('Normalize phone numbers (AT, prefix intl with +)', $html);
    $this->assertStringContainsString('value="Perform Normalization" name="_qf_Normalize_submit"', $html);
    $this->assertStringNotContainsString('Normalization completed', $html);
  }

  public function testPageAfterNormalization(): void {
    $this->setSettings(['normalization_stats' => ['contact' => 3, 'phone' => 2, 'address' => 1]]);
    file_put_contents(CRM_Core_Config::singleton()->configAndLogDir . '/' . self::LOG_FILE, "1,name\n");
    $this->logIn(['access CiviCRM', 'administer CiviCRM']);

    $html = $this->renderPage('state=done&log=1');

    $this->assertStringContainsString('Normalization completed with result counts as:', $html);
    $this->assertMatchesRegularExpression('#Contact:</td><td>3</td>.*Phone:</td><td>2</td>.*Address:</td><td>1</td>#s', $html);
    $this->assertStringContainsString('Download log file', $html);
  }

  public function testDownloadLog(): void {
    file_put_contents(CRM_Core_Config::singleton()->configAndLogDir . '/' . self::LOG_FILE, "1,name,first_name,anna,Anna\n");
    $this->logIn(['access CiviCRM', 'administer CiviCRM']);
    $_GET = $_REQUEST = ['q' => self::PATH, 'download' => '1'];
    $_SERVER['REQUEST_URI'] = '/' . self::PATH . '?download=1';
    $this->assertFalse(headers_sent());
    ob_start();
    try {
      CRM_Core_Invoke::_invoke(explode('/', self::PATH));
      $this->fail('The download should end the request');
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      // expected
    }
    finally {
      $output = ob_get_clean();
    }
    $this->assertSame("1,name,first_name,anna,Anna\n", $output);
  }

  /**
   * Unchecked boxes are not posted and stored as 0.
   */
  public function testSaveSettings(): void {
    $this->getTestForm(CRM_Admin_Form_Setting_Normalize::class, [
      'contact_OrgCaps' => '1',
      'phone_normalize' => '1',
      'address_CityCaps' => '2',
      'address_StreetCaps' => 'O',
      '_qf_Normalize_submit' => 'Save',
    ])->processForm();

    $this->assertEquals([
      'contact_FullFirst' => 0,
      'contact_OrgCaps' => '1',
      'phone_normalize' => '1',
      'phone_IntlPrefix' => 0,
      'address_CityCaps' => '2',
      'address_StreetCaps' => 'O',
      'address_Zip' => 0,
    ], array_intersect_key(CRM_Utils_Normalize::getSettings(), self::DEFAULT_SETTINGS));
  }

  public static function invalidRangeProvider(): array {
    $missing = [
      'from_contact_id' => 'Please enter start contact id.',
      'to_contact_id' => 'Please enter last contact id.',
      'batch_size' => 'Please enter Batch Size.',
    ];
    $notWhole = 'Please enter a positive whole number.';
    return [
      'nothing entered' => [[], $missing],
      'negative batch size' => [['from_contact_id' => '1', 'to_contact_id' => '5', 'batch_size' => '-1'], ['batch_size' => $notWhole]],
      'fractional batch size' => [['from_contact_id' => '1', 'to_contact_id' => '5', 'batch_size' => '2.5'], ['batch_size' => $notWhole]],
      'letters' => [['from_contact_id' => 'abc', 'to_contact_id' => '5x', 'batch_size' => '2'], ['from_contact_id' => $notWhole, 'to_contact_id' => $notWhole]],
      'reversed range' => [['from_contact_id' => '14', 'to_contact_id' => '10', 'batch_size' => '2'], ['to_contact_id' => "The last contact ID can't be less than the start contact ID."]],
    ];
  }

  /**
   * @dataProvider invalidRangeProvider
   */
  public function testPerformNormalizationNeedsValidRange(array $values, array $expectedErrors): void {
    $wrapper = $this->getTestForm(CRM_Admin_Form_Setting_Normalize::class, $values + [
      'contact_FullFirst' => '1',
      '_qf_Normalize_submit' => 'Perform Normalization',
    ])->processForm(FormWrapper::VALIDATED);
    $form = \Closure::bind(function () {
      return $this->form;
    }, $wrapper, FormWrapper::class)();

    foreach (['from_contact_id', 'to_contact_id', 'batch_size'] as $field) {
      $this->assertSame($expectedErrors[$field] ?? NULL, $form->getElementError($field), $field);
    }
    $this->assertNull(CRM_Utils_Normalize::getSettings('normalization_stats'));
  }

  /**
   * The form queues one task per batch and hands the queue to the web
   * runner, which returns to the page with the results.
   */
  public function testPerformNormalization(): void {
    $this->setSettings(['normalization_stats' => ['contact' => 3, 'phone' => 2, 'address' => 1]]);
    file_put_contents(CRM_Core_Config::singleton()->configAndLogDir . '/' . self::LOG_FILE, "1,name\n");

    $exit = NULL;
    try {
      $wrapper = $this->getTestForm(CRM_Admin_Form_Setting_Normalize::class, [
        'from_contact_id' => '10',
        'to_contact_id' => '14',
        'batch_size' => '2',
        'dry_run' => '1',
        'log_file' => '1',
        '_qf_Normalize_submit' => 'Perform Normalization',
      ])->processForm();
      // 6.21 keeps the exception, 5.69 throws it
      $exit = $wrapper->getException();
    }
    catch (CRM_Core_Exception_PrematureExitException $e) {
      $exit = $e;
    }

    $this->assertInstanceOf(CRM_Core_Exception_PrematureExitException::class, $exit);
    $this->assertStringContainsString('civicrm/queue/runner', $exit->errorData['url']);
    $this->assertFalse(CRM_Utils_Normalize::logFileExists(self::LOG_FILE));
    $this->assertEquals(['contact' => 0, 'phone' => 0, 'address' => 0], CRM_Utils_Normalize::getSettings('normalization_stats'));
    $tasks = [];
    $items = CRM_Core_DAO::executeQuery("SELECT data FROM civicrm_queue_item WHERE queue_name = 'normalize-contact' ORDER BY id");
    while ($items->fetch()) {
      $tasks[] = unserialize($items->data)->arguments;
    }
    $runner = unserialize(reset($_SESSION['queueRunners']));
    $this->assertStringContainsString('state=done&log=1', $runner->onEndUrl);
    $this->assertSame([
      [10, 11, TRUE, self::LOG_FILE],
      [12, 13, TRUE, self::LOG_FILE],
      [14, 14, TRUE, self::LOG_FILE],
    ], $tasks);
  }

  /**
   * The page and its menu item need "administer CiviCRM".
   */
  public function testAdminAccess(): void {
    $items = CRM_Core_Menu::items(TRUE);
    CRM_Core_Menu::build($items);
    $item = $items[self::PATH];

    $this->logIn(['access CiviCRM']);
    $this->assertFalse(CRM_Core_Permission::checkMenuItem($item));
    $this->assertFalse(CRM_Core_BAO_Navigation::checkPermission($this->findNavigationItem()));

    $this->logIn(['access CiviCRM', 'administer CiviCRM']);
    $this->assertTrue(CRM_Core_Permission::checkMenuItem($item));
    $navigationItem = $this->findNavigationItem();
    $this->assertTrue(CRM_Core_BAO_Navigation::checkPermission($navigationItem));
    $this->assertSame('Cividesk Normalize', $navigationItem['label']);
    $this->assertSame(['Administer', 'Customize Data and Screens'], $navigationItem['parents']);
  }

  /**
   * Opens the settings page as the logged-in user and returns its HTML.
   */
  private function renderPage(string $query = ''): string {
    $_GET = $_REQUEST = ['q' => self::PATH, 'reset' => 1];
    parse_str($query, $params);
    $_GET += $params;
    $_REQUEST += $params;
    $_SERVER['REQUEST_URI'] = '/' . self::PATH . '?reset=1' . ($query ? "&$query" : '');
    ob_start();
    try {
      CRM_Core_Invoke::_invoke(explode('/', self::PATH));
    }
    finally {
      $html = ob_get_clean();
    }
    return $html;
  }

  /**
   * The attributes of the navigation item that links to the settings page, as
   * the menu bar builds it, with the names of its parents.
   */
  private function findNavigationItem(): array {
    $menu = CRM_Core_BAO_Navigation::buildNavigationTree();
    CRM_Utils_Hook::navigationMenu($menu);
    CRM_Core_BAO_Navigation::fixNavigationMenu($menu);
    $item = $this->searchNavigation($menu, []);
    $this->assertNotNull($item, 'navigation item');
    return $item;
  }

  private function searchNavigation(array $nodes, array $parents): ?array {
    foreach ($nodes as $node) {
      if (strpos($node['attributes']['url'] ?? '', self::PATH) === 0) {
        return $node['attributes'] + ['parents' => $parents];
      }
      if (!empty($node['child'])) {
        $found = $this->searchNavigation($node['child'], array_merge($parents, [$node['attributes']['name']]));
        if ($found) {
          return $found;
        }
      }
    }
    return NULL;
  }

}
