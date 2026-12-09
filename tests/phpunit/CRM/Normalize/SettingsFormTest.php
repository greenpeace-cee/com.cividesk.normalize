<?php

use Civi\Test\FormTrait;
use Civi\Test\TransactionalInterface;

/**
 * The settings form civicrm/admin/setting/normalize and its menu item.
 *
 * @group headless
 */
class CRM_Normalize_SettingsFormTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  use FormTrait;

  private const PATH = 'civicrm/admin/setting/normalize';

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
