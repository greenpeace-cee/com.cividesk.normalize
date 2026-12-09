<?php

use Civi\Test\FormTrait;
use Civi\Test\FormWrapper;
use Civi\Test\TransactionalInterface;

/**
 * The settings page civicrm/admin/setting/normalize and its menu item.
 *
 * @group headless
 */
class CRM_Normalize_SettingsPageTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  use FormTrait;

  private const PATH = 'civicrm/admin/setting/normalize';

  public function testPage(): void {
    $this->setSettings(['address_StreetCaps' => 2]);
    $this->logIn(['access CiviCRM', 'administer normalize']);
    $html = $this->renderPage();

    foreach (['contact_FullFirst', 'phone_normalize', 'phone_IntlPrefix', 'address_Zip'] as $checked) {
      $this->assertMatchesRegularExpression('/<input[^>]+name="' . $checked . '"[^>]+checked/', $html, $checked);
    }
    $this->assertDoesNotMatchRegularExpression('/<input[^>]+name="contact_OrgCaps"[^>]+checked/', $html);
    $this->assertMatchesRegularExpression('/<input[^>]+value="2"[^>]+name="address_StreetCaps"[^>]+checked/', $html);
    $this->assertMatchesRegularExpression('/<input[^>]+value="0"[^>]+name="address_CityCaps"[^>]+checked/', $html);
  }

  /**
   * Saving as a browser posts it: a toggle that is off sends ''.
   */
  public function testSubmit(): void {
    $this->submitSettingsPage([
      'contact_FullFirst' => '',
      'contact_OrgCaps' => '1',
      'phone_normalize' => '1',
      'phone_IntlPrefix' => '',
      'address_StreetCaps' => '0',
      'address_CityCaps' => '2',
      'address_Zip' => '',
    ]);

    $this->assertEquals([
      'contact_FullFirst' => FALSE,
      'contact_OrgCaps' => TRUE,
      'phone_normalize' => TRUE,
      'phone_IntlPrefix' => FALSE,
      'address_CityCaps' => 2,
      'address_StreetCaps' => 0,
      'address_Zip' => FALSE,
    ], CRM_Utils_Normalize::getSettings());
    $contact = ['contact_type' => 'Individual', 'first_name' => 'anna'];
    CRM_Utils_Normalize::singleton()->normalize_contact($contact);
    $this->assertSame('anna', $contact['first_name']);
  }

  /**
   * The page and its menu item need "administer normalize", which
   * "administer CiviCRM" implies.
   */
  public function testAdminAccess(): void {
    $items = CRM_Core_Menu::items(TRUE);
    CRM_Core_Menu::build($items);
    $item = $items[self::PATH];

    $this->logIn(['access CiviCRM']);
    $this->assertFalse(CRM_Core_Permission::checkMenuItem($item));
    $this->assertFalse(CRM_Core_BAO_Navigation::checkPermission($this->findNavigationItem()));

    foreach ([['access CiviCRM', 'administer normalize'], ['access CiviCRM', 'administer CiviCRM']] as $permissions) {
      $this->logIn($permissions);
      $this->assertTrue(CRM_Core_Permission::checkMenuItem($item), implode(', ', $permissions));
      $navigationItem = $this->findNavigationItem();
      $this->assertTrue(CRM_Core_BAO_Navigation::checkPermission($navigationItem), implode(', ', $permissions));
    }
    $this->assertSame(['Administer', 'System Settings'], $navigationItem['parents']);
  }

  /**
   * Submits the settings page like a browser.
   */
  private function submitSettingsPage(array $values): void {
    $wrapper = $this->getTestForm(CRM_Admin_Form_Generic::class, $values, ['q' => self::PATH])
      ->processForm(FormWrapper::VALIDATED);
    $this->assertSame([], $wrapper->getValidationOutput());
    $form = \Closure::bind(fn() => $this->form, $wrapper, FormWrapper::class)();
    $form->mainProcess(FALSE);
    $this->setSettings([]);
  }

  /**
   * Opens the settings page as the logged-in user and returns its HTML.
   */
  private function renderPage(): string {
    $_GET = $_REQUEST = ['q' => self::PATH, 'reset' => 1];
    $_SERVER['REQUEST_URI'] = '/' . self::PATH . '?reset=1';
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
