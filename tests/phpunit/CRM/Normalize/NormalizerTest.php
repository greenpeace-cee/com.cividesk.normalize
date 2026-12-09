<?php

use Civi\Test\TransactionalInterface;

/**
 * CRM_Utils_Normalize, called directly.
 *
 * @group headless
 */
class CRM_Normalize_NormalizerTest extends CRM_Normalize_Test_NormalizeTestCase implements TransactionalInterface {

  public static function individualNameProvider(): array {
    return [
      'hyphen' => ['first_name', 'jean-pierre', 'Jean-Pierre'],
      'particle lowercased' => ['last_name', 'DE castignac', 'de Castignac'],
      'apostrophe' => ['last_name', "o'brien", "O'Brien"],
      'Mc' => ['last_name', 'mcdonald', 'McDonald'],
      'several particles' => ['last_name', 'von der leyen', 'von der Leyen'],
      'particle alone' => ['last_name', 'de', 'De'],
      'all capitals' => ['first_name', 'JOHN', 'John'],
      'all capitals with umlauts' => ['last_name', 'ÖZTÜRK', 'Öztürk'],
      'all capitals, umlaut inside' => ['last_name', 'MÜLLER', 'Müller'],
      'all capitals with hyphen' => ['first_name', 'MARIA-THERESIA', 'Maria-Theresia'],
      'all capitals with apostrophe' => ['last_name', "O'BRIEN", "O'Brien"],
      'all capitals with Mc' => ['last_name', 'MCDONALD', 'McDonald'],
      'all capitals, short' => ['last_name', 'AL', 'Al'],
      'all capitals, particles' => ['last_name', 'VON DER LEYEN', 'von der Leyen'],
      'Roman numeral kept' => ['last_name', 'SMITH III', 'Smith III'],
      'Roman numerals II to X kept' => ['last_name', 'HENRY VIII, IX, X', 'Henry VIII, IX, X'],
      'word starting like a numeral' => ['first_name', 'IVAN', 'Ivan'],
      'single capital letter kept' => ['middle_name', 'J.', 'J.'],
      'mixed case kept' => ['last_name', 'DiCaprio', 'DiCaprio'],
      'mixed case with capital Mc kept' => ['last_name', 'McDONALD', 'McDONALD'],
      'umlaut inside' => ['last_name', 'müller', 'Müller'],
      'umlaut first' => ['last_name', 'über', 'Über'],
      'accent first' => ['first_name', 'élodie', 'Élodie'],
      'invalid UTF-8 kept' => ['last_name', "m\xFCller", "M\xFCller"],
      'middle name' => ['middle_name', 'maria', 'Maria'],
      'nick name' => ['nick_name', 'smith-jones', 'Smith-Jones'],
      'nick name in capitals kept' => ['nick_name', 'JJ', 'JJ'],
      'merge placeholder' => ['last_name', 'null', 'null'],
    ];
  }

  /**
   * @dataProvider individualNameProvider
   */
  public function testIndividualName(string $field, string $input, string $expected): void {
    $contact = ['contact_type' => 'Individual', $field => $input];
    $this->assertTrue((new CRM_Utils_Normalize())->normalize_contact($contact));
    $this->assertSame($expected, $contact[$field]);
  }

  public static function organizationNameProvider(): array {
    return [
      'legal form with dots' => ['IT bliss, l.l.c.', 'IT Bliss, L.L.C.'],
      'and stays lowercase, Co gets a dot' => ['frank and sons moving co', 'Frank and Sons Moving Co.'],
      'Inc.' => ['acme inc.', 'Acme Inc.'],
      'of' => ['bank of austria', 'Bank of Austria'],
      'umlaut first' => ['österreichische post', 'Österreichische Post'],
      'abbreviations kept' => ['ÖBB-Personenverkehr AG', 'ÖBB-Personenverkehr AG'],
    ];
  }

  /**
   * @dataProvider organizationNameProvider
   */
  public function testOrganizationName(string $input, string $expected): void {
    $contact = ['contact_type' => 'Organization', 'organization_name' => $input];
    (new CRM_Utils_Normalize())->normalize_contact($contact);
    $this->assertSame($expected, $contact['organization_name']);
  }

  public function testNamesAreKeptWithoutFullFirst(): void {
    $this->setSettings(['contact_FullFirst' => '0']);
    $contact = ['contact_type' => 'Individual', 'first_name' => 'jean-pierre', 'last_name' => 'DE castignac'];
    (new CRM_Utils_Normalize())->normalize_contact($contact);
    $this->assertSame('jean-pierre', $contact['first_name']);
    $this->assertSame('DE castignac', $contact['last_name']);
  }

  public function testOrgCapsCapitalizesOrganizationNamesOnly(): void {
    $this->setSettings(['contact_OrgCaps' => '1']);
    $normalizer = new CRM_Utils_Normalize();
    $organization = ['contact_type' => 'Organization', 'organization_name' => 'bank of austria'];
    $normalizer->normalize_contact($organization);
    $this->assertSame('BANK OF AUSTRIA', $organization['organization_name']);

    $individual = ['contact_type' => 'Individual', 'last_name' => 'huber', 'organization_name' => 'bank of austria'];
    $normalizer->normalize_contact($individual);
    $this->assertSame('Huber', $individual['last_name']);
    $this->assertSame('Bank of Austria', $individual['organization_name']);
  }

  /**
   * Expected phone and phone_type_id with the international format.
   */
  public static function phoneProvider(): array {
    return [
      'Austrian mobile' => ['0664 1234567', '+43 664 1234567', 2],
      'Austrian mobile without spaces' => ['06641234567', '+43 664 1234567', 2],
      'Austrian mobile, international' => ['+436641234567', '+43 664 1234567', 2],
      'country code without +' => ['436641234567', '+43 664 1234567', 2],
      'Vienna landline' => ['01 5321234', '+43 1 5321234', 1],
      'short Vienna number' => ['12345', '+43 1 2345', 1],
      'German landline with 00' => ['0049 30 1234567', '+49 30 1234567', 1],
    ];
  }

  /**
   * @dataProvider phoneProvider
   */
  public function testPhoneInInternationalFormat(string $input, string $expected, int $expectedType): void {
    $phone = ['phone' => $input, 'phone_type_id' => NULL];
    $this->assertTrue((new CRM_Utils_Normalize())->normalize_phone($phone));
    $this->assertSame($expected, $phone['phone']);
    $this->assertSame($expectedType, $phone['phone_type_id']);
  }

  public function testPhoneInNationalFormatForTheDefaultCountry(): void {
    $this->setSettings(['phone_IntlPrefix' => '0']);
    $normalizer = new CRM_Utils_Normalize();
    $austrian = ['phone' => '+43 664 1234567', 'phone_type_id' => 1];
    $normalizer->normalize_phone($austrian);
    $this->assertSame('0664 1234567', $austrian['phone']);
    $german = ['phone' => '0049 30 1234567', 'phone_type_id' => 1];
    $normalizer->normalize_phone($german);
    $this->assertSame('+49 30 1234567', $german['phone']);
  }

  public function testPhoneTypeWithoutFormatting(): void {
    $this->setSettings(['phone_IntlPrefix' => '0', 'phone_normalize' => '0']);
    $phone = ['phone' => '0664/1234567', 'phone_type_id' => 1];
    $this->assertTrue((new CRM_Utils_Normalize())->normalize_phone($phone));
    $this->assertSame('0664/1234567', $phone['phone']);
    $this->assertSame(2, $phone['phone_type_id']);
  }

  public static function invalidPhoneProvider(): array {
    return [
      'letters' => [['phone' => 'abc', 'phone_type_id' => 1]],
      'too short' => [['phone' => '0664', 'phone_type_id' => 1]],
      'empty number' => [['phone' => '', 'phone_type_id' => 1]],
      'empty array' => [[]],
    ];
  }

  /**
   * @dataProvider invalidPhoneProvider
   */
  public function testInvalidPhoneIsLeftAlone(array $phone): void {
    $original = $phone;
    $this->assertFalse((new CRM_Utils_Normalize())->normalize_phone($phone));
    $this->assertSame($original, $phone);
  }

  public static function phoneTypeProvider(): array {
    return [
      'landline saved as fax' => ['01 5321234', 3, 1],
      'mobile saved as phone' => ['0664 1234567', 1, 2],
      'landline or mobile, phone kept' => ['+1 202 555 0100', 1, 1],
      'landline or mobile, mobile kept' => ['+1 202 555 0100', 2, 2],
      'landline or mobile, fax becomes phone' => ['+1 202 555 0100', 3, 1],
      'landline or mobile, none becomes phone' => ['+1 202 555 0100', NULL, 1],
      'toll-free keeps its type' => ['0800 123456', 3, 3],
      'toll-free without type' => ['0800 123456', NULL, NULL],
    ];
  }

  /**
   * The phone type follows the number type. A number that can be a landline
   * or a mobile keeps phone or mobile; number types without a CiviCRM phone
   * type (e.g. toll-free) keep any type.
   *
   * @dataProvider phoneTypeProvider
   */
  public function testPhoneType(string $number, ?int $type, ?int $expected): void {
    $phone = ['phone' => $number, 'phone_type_id' => $type];
    $this->assertTrue((new CRM_Utils_Normalize())->normalize_phone($phone));
    $this->assertSame($expected, $phone['phone_type_id']);
  }

  /**
   * Phone types are found by name, not by a fixed value.
   */
  public function testPhoneTypeFollowsOptionValue(): void {
    \Civi\Api4\OptionValue::update(FALSE)
      ->addWhere('option_group_id:name', '=', 'phone_type')
      ->addWhere('name', '=', 'Mobile')
      ->addValue('value', 7)
      ->execute();
    \Civi::cache('metadata')->clear();
    CRM_Core_PseudoConstant::flush();
    $mobile = ['phone' => '0664 1234567', 'phone_type_id' => 1];
    (new CRM_Utils_Normalize())->normalize_phone($mobile);
    $this->assertEquals(7, $mobile['phone_type_id']);
    $ambiguous = ['phone' => '+1 202 555 0100', 'phone_type_id' => 7];
    (new CRM_Utils_Normalize())->normalize_phone($ambiguous);
    $this->assertEquals(7, $ambiguous['phone_type_id']);
  }

  /**
   * Only numbers that can be a landline or a mobile need the stored type.
   */
  public function testStoredPhoneTypeOnlyForAmbiguousNumbers(): void {
    $phone = ['id' => 1, 'phone' => '0800 123456'];
    $this->assertTrue((new CRM_Utils_Normalize())->normalize_phone($phone));
    $this->assertArrayNotHasKey('phone_type_id', $phone);
  }

  /**
   * A phone type the site doesn't have leaves the type unchanged.
   */
  public function testMissingPhoneType(): void {
    \Civi\Api4\OptionValue::delete(FALSE)
      ->addWhere('option_group_id:name', '=', 'phone_type')
      ->addWhere('name', '=', 'Mobile')
      ->execute();
    \Civi::cache('metadata')->clear();
    CRM_Core_PseudoConstant::flush();
    $phone = ['phone' => '0664 1234567', 'phone_type_id' => 3];
    $this->assertTrue((new CRM_Utils_Normalize())->normalize_phone($phone));
    $this->assertSame(3, $phone['phone_type_id']);
  }

  public function testPhoneWithoutDefaultCountryIsReadAsUs(): void {
    $normalizer = new CRM_Utils_Normalize();
    \Closure::bind(function () {
      $this->_country = NULL;
    }, $normalizer, CRM_Utils_Normalize::class)();
    $phone = ['phone' => '202 555 0100', 'phone_type_id' => 1];
    $this->assertTrue($normalizer->normalize_phone($phone));
    $this->assertSame('+1 202-555-0100', $phone['phone']);
  }

  public static function callShapeProvider(): array {
    return [
      'new instance, phone type 1' => [FALSE, ['phone_type_id' => 1, 'phone' => '+43664 1234567']],
      'singleton, phone type NULL' => [TRUE, ['phone' => '+436641234567', 'phone_type_id' => NULL]],
      'singleton, number only' => [TRUE, ['phone' => '+436641234567']],
    ];
  }

  /**
   * Code outside the extension formats numbers with normalize_phone() and
   * reads back only the number.
   *
   * @dataProvider callShapeProvider
   */
  public function testCallShapes(bool $singleton, array $phone): void {
    $normalizer = $singleton ? CRM_Utils_Normalize::singleton() : new CRM_Utils_Normalize();
    $this->assertTrue($normalizer->normalize_phone($phone));
    $this->assertSame('+43 664 1234567', $phone['phone']);
  }

  public static function addressCapsProvider(): array {
    $address = [
      'street_address' => 'main st ne 5',
      'supplemental_address_1' => 'top 3',
      'supplemental_address_2' => 'hinterhaus',
      'city' => 'new york',
    ];
    $capitals = [
      'street_address' => 'MAIN ST NE 5',
      'supplemental_address_1' => 'TOP 3',
      'supplemental_address_2' => 'HINTERHAUS',
      'city' => 'NEW YORK',
    ];
    $firstLetters = [
      'street_address' => 'Main St NE 5',
      'supplemental_address_1' => 'Top 3',
      'supplemental_address_2' => 'Hinterhaus',
      'city' => 'New York',
    ];
    return [
      'no format' => ['0', '0', $address, $address],
      'capitals' => ['1', '1', $address, $capitals],
      'first letters and directionals' => ['2', '2', $address, $firstLetters],
    ];
  }

  /**
   * @dataProvider addressCapsProvider
   */
  public function testAddressCaps(string $cityCaps, string $streetCaps, array $address, array $expected): void {
    $this->setSettings(['address_CityCaps' => $cityCaps, 'address_StreetCaps' => $streetCaps]);
    $this->assertTrue((new CRM_Utils_Normalize())->normalize_address($address));
    $this->assertSame($expected, $address);
  }

  /**
   * Fields that are not saved stay out of the address.
   */
  public function testAddressCapsOnlyChangeGivenFields(): void {
    $this->setSettings(['address_CityCaps' => '2', 'address_StreetCaps' => '2']);
    $address = ['city' => 'wien'];
    (new CRM_Utils_Normalize())->normalize_address($address);
    $this->assertSame(['city' => 'Wien'], $address);
  }

  public static function postalCodeProvider(): array {
    return [
      'valid Austrian' => [self::AUSTRIA, '1010', FALSE],
      'Austrian code that does not exist' => [self::AUSTRIA, '1234', TRUE],
      'valid German' => [self::GERMANY, '10115', FALSE],
      'German with four digits' => [self::GERMANY, '1011', TRUE],
      'country without a format' => [self::SWITZERLAND, '1', FALSE],
    ];
  }

  /**
   * An invalid postal code is kept and reported as a status message.
   *
   * @dataProvider postalCodeProvider
   */
  public function testPostalCode(int $countryId, string $postalCode, bool $invalid): void {
    $this->popStatusMessages();
    $address = ['country_id' => $countryId, 'postal_code' => $postalCode];
    (new CRM_Utils_Normalize())->normalize_address($address);
    $this->assertSame($postalCode, $address['postal_code']);
    $this->assertSame($invalid ? ["Invalid Zip Code format $postalCode"] : [], $this->popStatusMessages());
  }

  public function testPostalCodeIsNotCheckedWithoutCountryOrSetting(): void {
    $this->popStatusMessages();
    $address = ['postal_code' => '1234'];
    (new CRM_Utils_Normalize())->normalize_address($address);
    $this->setSettings(['address_Zip' => '0']);
    $address = ['postal_code' => '1234', 'country_id' => self::AUSTRIA];
    (new CRM_Utils_Normalize())->normalize_address($address);
    $this->assertSame([], $this->popStatusMessages());
  }

}
