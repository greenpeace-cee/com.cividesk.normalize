<?php

namespace Civi\Api4\Action\PhoneNumber;

use Civi\Api4\Generic\AbstractAction;
use Civi\Api4\Generic\Result;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * Parses a phone number and returns its formats and type.
 *
 * Invalid numbers return valid = FALSE, and the number as given as
 * "normalized".
 */
class Parse extends AbstractAction {

  /**
   * The phone number
   *
   * @var string
   * @required
   */
  protected $phone;

  /**
   * Region (country code, e.g. AT) of numbers without a country code.
   *
   * Default: the default country, or US if there is none.
   *
   * @var string
   */
  protected $region;

  public function _run(Result $result) {
    $normalizer = \CRM_Utils_Normalize::singleton();
    $region = $this->region ? strtoupper($this->region) : $normalizer->getRegion();
    if (!in_array($region, PhoneNumberUtil::getInstance()->getSupportedRegions(), TRUE)) {
      throw new \CRM_Core_Exception('Unknown region: ' . $region . ($this->region ? '' : ' (default country)'));
    }
    $row = [
      'phone' => $this->phone,
      'region' => $region,
      'valid' => FALSE,
      'e164' => NULL,
      'international' => NULL,
      'national' => NULL,
      'number_type' => NULL,
      'phone_type_id' => NULL,
      'normalized' => $this->phone,
    ];
    $phoneUtil = PhoneNumberUtil::getInstance();
    try {
      $number = $phoneUtil->parse((string) $this->phone, $region);
    }
    catch (NumberParseException $e) {
      $result[] = $row;
      return;
    }
    if ($phoneUtil->isValidNumber($number)) {
      $type = $phoneUtil->getNumberType($number);
      $row = array_merge($row, [
        'valid' => TRUE,
        'e164' => $phoneUtil->format($number, PhoneNumberFormat::E164),
        'international' => $phoneUtil->format($number, PhoneNumberFormat::INTERNATIONAL),
        'national' => $phoneUtil->format($number, PhoneNumberFormat::NATIONAL),
        'number_type' => $type->name,
        'phone_type_id' => $normalizer->mapPhoneNumberTypeToCivi($type) ?: NULL,
        'normalized' => $normalizer->formatPhone($number, $region) ?? $this->phone,
      ]);
    }
    $result[] = $row;
  }

}
