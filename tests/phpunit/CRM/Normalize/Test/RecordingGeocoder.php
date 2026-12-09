<?php

/**
 * A geocoder that records the addresses it gets.
 */
class CRM_Normalize_Test_RecordingGeocoder {

  /**
   * @var array[]
   */
  public static $addresses = [];

  public static function format(&$values, $stateName = FALSE) {
    self::$addresses[] = $values;
    return TRUE;
  }

}
