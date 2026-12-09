<?php

namespace Civi\Api4;

/**
 * Phone numbers: parse, validate and format them as the extension does.
 *
 * Use this instead of calling libphonenumber directly.
 *
 * @searchable none
 * @package Civi\Api4
 */
class PhoneNumber extends Generic\AbstractEntity {

  /**
   * @param bool $checkPermissions
   * @return \Civi\Api4\Action\PhoneNumber\Parse
   */
  public static function parse($checkPermissions = TRUE) {
    return (new Action\PhoneNumber\Parse(__CLASS__, __FUNCTION__))
      ->setCheckPermissions($checkPermissions);
  }

  /**
   * @param bool $checkPermissions
   * @return \Civi\Api4\Generic\BasicGetFieldsAction
   */
  public static function getFields($checkPermissions = TRUE) {
    return (new Generic\BasicGetFieldsAction(__CLASS__, __FUNCTION__, function () {
      return [
        ['name' => 'phone', 'data_type' => 'String', 'description' => 'The number as given'],
        ['name' => 'region', 'data_type' => 'String', 'description' => 'Region (country code) of numbers without a country code'],
        ['name' => 'valid', 'data_type' => 'Boolean', 'description' => 'Whether the number is valid'],
        ['name' => 'e164', 'data_type' => 'String', 'description' => 'E.164 format, e.g. +436641234567'],
        ['name' => 'international', 'data_type' => 'String', 'description' => 'International format, e.g. +43 664 1234567'],
        ['name' => 'national', 'data_type' => 'String', 'description' => 'National format, e.g. 0664 1234567'],
        ['name' => 'number_type', 'data_type' => 'String', 'description' => 'libphonenumber number type, e.g. MOBILE or FIXED_LINE'],
        ['name' => 'phone_type_id', 'data_type' => 'Integer', 'description' => 'CiviCRM phone type for the number type, if there is one'],
        ['name' => 'normalized', 'data_type' => 'String', 'description' => 'The number as a save would store it with the current settings, with the region as the default country'],
      ];
    }))->setCheckPermissions($checkPermissions);
  }

  public static function permissions(): array {
    return [
      'meta' => ['access CiviCRM'],
      'default' => ['access CiviCRM'],
    ];
  }

}
