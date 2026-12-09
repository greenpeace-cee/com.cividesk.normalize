<?php

/**
 * Contact.NormalizeRange API: normalizes the contacts of a range of contact
 * IDs, with their phones and addresses.
 *
 * @param array $params
 * @return array
 *   One value per changed field: contact_id, entity, id, field, old, new.
 *   An error result has the changes saved before the error in "values".
 */
function civicrm_api3_contact_normalizerange($params) {
  $fromContactId = (int) $params['from_contact_id'];
  $toContactId = (int) $params['to_contact_id'];
  $batchSize = max(1, (int) $params['batch_size']);
  if ($fromContactId > $toContactId) {
    return civicrm_api3_create_error('To Contact Id can\'t be less than From Contact Id!');
  }
  $changes = [];
  try {
    for ($startId = $fromContactId; $startId <= $toContactId; $startId += $batchSize) {
      $endId = min($startId + $batchSize - 1, $toContactId);
      CRM_Utils_Normalize::processNormalization($startId, $endId, !empty($params['dry_run']), $changes);
    }
  }
  catch (Throwable $e) {
    Civi::log()->error('Contact.normalizerange failed', ['exception' => $e]);
    $data = $e instanceof CRM_Core_Exception ? $e->getErrorData() : [];
    unset($data['exception']);
    // The changes saved so far
    return civicrm_api3_create_error($e->getMessage(), ['values' => _civicrm_api3_contact_normalizerange_sort($changes)] + $data);
  }
  return civicrm_api3_create_success(_civicrm_api3_contact_normalizerange_sort($changes), $params, 'Contact', 'normalizerange');
}

/**
 * Sorts changes by contact, then contacts before phones before addresses.
 */
function _civicrm_api3_contact_normalizerange_sort(array $changes): array {
  $order = array_flip(['Contact', 'Phone', 'Address']);
  usort($changes, fn($a, $b) => [$a['contact_id'], $order[$a['entity']]] <=> [$b['contact_id'], $order[$b['entity']]]);
  return $changes;
}

function _civicrm_api3_contact_normalizerange_spec(&$params) {
  $params['from_contact_id']['api.required'] = 1;
  $params['from_contact_id']['title'] = 'First contact Id';
  $params['from_contact_id']['type'] = CRM_Utils_Type::T_INT;
  $params['to_contact_id']['api.required'] = 1;
  $params['to_contact_id']['title'] = 'Last contact Id';
  $params['to_contact_id']['type'] = CRM_Utils_Type::T_INT;
  $params['batch_size']['api.required'] = 1;
  $params['batch_size']['title'] = 'Batch size (min 1)';
  $params['batch_size']['description'] = 'Contacts loaded at a time';
  $params['batch_size']['type'] = CRM_Utils_Type::T_INT;
  $params['dry_run']['title'] = 'Dry Run';
  $params['dry_run']['description'] = 'Only return the changes, don\'t save them';
  $params['dry_run']['type'] = CRM_Utils_Type::T_BOOLEAN;
}
