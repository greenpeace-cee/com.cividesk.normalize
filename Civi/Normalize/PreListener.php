<?php

namespace Civi\Normalize;

use Civi\Core\Attribute\CiviEventListener;
use Civi\Core\Event\PreEvent;

/**
 * Normalizes contacts, phones and addresses before they are saved.
 */
class PreListener {

  /**
   * Runs early, so that other listeners and functional hook_civicrm_pre
   * implementations (priority -100) see the normalized values, whatever the
   * order of the extensions.
   */
  #[CiviEventListener(event: 'hook_civicrm_pre', priority: 100)]
  public function onPre(PreEvent $event): void {
    if (!in_array($event->action, ['create', 'edit'], TRUE)) {
      return;
    }
    switch ($event->entity) {
      case 'Individual':
      case 'Organization':
      case 'Household':
        \CRM_Utils_Normalize::singleton()->normalize_contact($event->params);
        break;

      case 'Phone':
        \CRM_Utils_Normalize::singleton()->normalize_phone($event->params);
        break;

      case 'Address':
        \CRM_Utils_Normalize::singleton()->normalize_address($event->params);
        break;
    }
  }

}
