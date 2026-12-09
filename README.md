# Cividesk Normalize

## Description

This [CiviCRM](https://www.civicrm.org) extension normalizes contact data before it is saved. It works for the back-end, public forms, imports and the APIs.

What it normalizes:

* **Names:** the first letter of each word in first, middle, last, nick, legal, organization and household names is capitalized. Words of individual names written in capitals are lowercased first, so `MÜLLER` becomes `Müller`. Roman numerals such as `III` and nick names keep their capitals. Particles such as "de" or "von" stay lowercase. Organization names keep their capitals, and legal forms such as LLC are capitalized.
* **Phone numbers:** valid numbers are formatted in the international or national format. The phone type follows the number, so a mobile number gets the type "Mobile". A number that can be a landline or a mobile keeps the type "Phone" or "Mobile".
* **Addresses:** street address and city can be written in capitals or with the first letter of each word capitalized. Postal codes of some countries are checked, and a message is shown when one has the wrong format. The address is saved anyway.

## Requirements

* CiviCRM 6.21 or later, PHP 8.5
* Run `composer install --no-dev` in the extension directory. It installs [libphonenumber](https://github.com/giggsey/libphonenumber-for-php-lite).

## Configuration

The settings are on the page "Administer > System Settings > Cividesk Normalize Settings" (`civicrm/admin/setting/normalize`). The page needs the permission "administer normalize" or "administer CiviCRM".

Phone numbers without a country code belong to the default country of the localization settings.

## APIs

### PhoneNumber.parse (API4)

Parses a phone number. Other extensions should use it instead of calling libphonenumber themselves. It needs the permission "access CiviCRM".

Parameters:

* `phone`: the number
* `region`: the country code for numbers without one, e.g. `AT`. The default is the default country, or `US` if there is none. An unknown region is an error.

It returns whether the number is valid, its E.164, international and national formats, and its type. `normalized` is the number as a save would store it if the region were the default country.

### Contact.normalizerange (API3)

Normalizes the contacts with IDs from `from_contact_id` to `to_contact_id`, with their phones and addresses. It works through `batch_size` contact IDs at a time. Shared addresses change with their master address and are not listed in the result. It needs the permission "administer CiviCRM".

It returns one value per changed field: `contact_id`, `entity`, `id`, `field`, `old` and `new`. With `dry_run`, nothing is saved. If it fails, the error result lists the changes saved before the error.

## Development

Run `composer install` in the extension directory. Then run the tests with `CIVICRM_UF=UnitTests phpunit9`.
