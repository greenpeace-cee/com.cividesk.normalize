<?php

/**
 * Contact.NormalizeRange API: normalizes the contacts of a range of contact
 * IDs, with their phones and addresses.
 *
 * @param array $params
 * @return array
 *   One value per changed field: contact_id, entity, id, field, old, new
 */
function civicrm_api3_contact_normalizerange($params) {
  $fromContactId = (int) $params['from_contact_id'];
  $toContactId = (int) $params['to_contact_id'];
  $batchSize = max(1, (int) $params['batch_size']);
  if ($fromContactId > $toContactId) {
    return civicrm_api3_create_error('To Contact Id can\'t be less than From Contact Id!');
  }
  $changes = [];
  for ($startId = $fromContactId; $startId <= $toContactId; $startId += $batchSize) {
    $endId = min($startId + $batchSize - 1, $toContactId);
    $changes = array_merge($changes, CRM_Utils_Normalize::processNormalization($startId, $endId, !empty($params['dry_run'])));
  }
  return civicrm_api3_create_success($changes, $params, 'Contact', 'normalizerange');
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
