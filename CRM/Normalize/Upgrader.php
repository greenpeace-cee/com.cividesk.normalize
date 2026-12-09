<?php
declare(strict_types = 1);

/**
 * Upgrade steps.
 */
final class CRM_Normalize_Upgrader extends \CRM_Extension_Upgrader_Base {

  /**
   * Stores "no change" of the street and city options as 0 (the old settings
   * form saved the letter "O"), and removes the statistics of the removed
   * bulk form.
   */
  public function upgrade_2000(): bool {
    $domainIds = \Civi\Api4\Domain::get(FALSE)->addSelect('id')->execute()->column('id');
    foreach ($domainIds as $domainId) {
      $settings = \Civi::settings($domainId);
      foreach (['address_StreetCaps', 'address_CityCaps'] as $name) {
        if (!in_array((string) $settings->get($name), ['0', '1', '2'], TRUE)) {
          $settings->set($name, 0);
        }
      }
    }
    \CRM_Core_DAO::executeQuery("DELETE FROM civicrm_setting WHERE name = 'normalization_stats'");
    return TRUE;
  }

}
