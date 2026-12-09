<?php

use Civi\Api4\PhoneNumber;
use Civi\Test\TransactionalInterface;

/**
 * API4 PhoneNumber.parse
 *
 * @group headless
 */
class CRM_Normalize_PhoneNumberApiTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  public function testValidNumber(): void {
    $result = PhoneNumber::parse(FALSE)->setPhone('0664 1234567')->execute()->single();
    $this->assertSame([
      'phone' => '0664 1234567',
      'region' => 'AT',
      'valid' => TRUE,
      'e164' => '+436641234567',
      'international' => '+43 664 1234567',
      'national' => '0664 1234567',
      'number_type' => 'MOBILE',
      'phone_type_id' => 2,
      'normalized' => '+43 664 1234567',
    ], $result);
  }

  /**
   * A number checked for a given region, as when validating numbers from a
   * form for one country.
   */
  public function testRegion(): void {
    $result = PhoneNumber::parse(FALSE)->setPhone('030 1234567')->setRegion('de')->execute()->single();
    $this->assertSame('DE', $result['region']);
    $this->assertTrue($result['valid']);
    $this->assertSame('+49 30 1234567', $result['international']);
    $this->assertSame('FIXED_LINE', $result['number_type']);
    $this->assertSame(1, $result['phone_type_id']);

    // Only national numbers of the region are formatted nationally
    $this->setSettings(['phone_IntlPrefix' => '0']);
    $this->assertSame('030 1234567', PhoneNumber::parse(FALSE)->setPhone('+49 30 1234567')->setRegion('DE')->execute()->single()['normalized']);
    $this->assertSame('+49 30 1234567', PhoneNumber::parse(FALSE)->setPhone('+49 30 1234567')->execute()->single()['normalized']);
  }

  public static function invalidProvider(): array {
    return [
      'too short' => ['0664'],
      'letters' => ['abc'],
    ];
  }

  /**
   * @dataProvider invalidProvider
   */
  public function testInvalidNumber(string $phone): void {
    $this->assertSame([
      'phone' => $phone,
      'region' => 'AT',
      'valid' => FALSE,
      'e164' => NULL,
      'international' => NULL,
      'national' => NULL,
      'number_type' => NULL,
      'phone_type_id' => NULL,
      'normalized' => $phone,
    ], PhoneNumber::parse(FALSE)->setPhone($phone)->execute()->single());
  }

  public function testUnknownRegion(): void {
    $this->expectException(CRM_Core_Exception::class);
    $this->expectExceptionMessage('Unknown region: XX');
    PhoneNumber::parse(FALSE)->setPhone('+43 664 1234567')->setRegion('XX')->execute();
  }

  public static function normalizedProvider(): array {
    $cases = [];
    foreach (['0664 1234567', '01 5321234', '0049 30 1234567', '436641234567'] as $number) {
      $cases[$number . ', international'] = [$number, ['phone_IntlPrefix' => '1']];
      $cases[$number . ', national'] = [$number, ['phone_IntlPrefix' => '0']];
      $cases[$number . ', unformatted'] = [$number, ['phone_IntlPrefix' => '0', 'phone_normalize' => '0']];
    }
    return $cases;
  }

  /**
   * "normalized" is what a save stores.
   *
   * @dataProvider normalizedProvider
   */
  public function testNormalizedMatchesSave(string $number, array $settings): void {
    $this->setSettings($settings);
    $phone = ['phone' => $number, 'phone_type_id' => NULL];
    CRM_Utils_Normalize::singleton()->normalize_phone($phone);
    $this->assertSame($phone['phone'], PhoneNumber::parse(FALSE)->setPhone($number)->execute()->single()['normalized']);
  }

  public function testNeedsAccessCiviCRM(): void {
    $this->logIn(['view all contacts']);
    try {
      PhoneNumber::parse()->setPhone('0664 1234567')->execute();
      $this->fail('PhoneNumber.parse should need access CiviCRM');
    }
    catch (\Civi\API\Exception\UnauthorizedException $e) {
      $this->assertStringContainsString('Authorization failed', $e->getMessage());
    }

    $this->logIn(['access CiviCRM']);
    $this->assertTrue(PhoneNumber::parse()->setPhone('0664 1234567')->execute()->single()['valid']);
  }

}
