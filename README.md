# Cividesk Normalize

## Description

This [CiviCRM](https://www.civicrm.org) extension normalizes your data before it is saved to the database. It therefore works from the back-end, with public form submissions such as profiles, contribution, event registration and membership creation/renewal pages as well as with data imports and the APIs.

It can normalize first, middle, last and company names, phone numbers, and addresses including zip codes.

It is configurable so you have the choice between multiple options for normalizing (ie. all caps, first cap then lower case, etc), and recognizes special cases, local names and abbreviations for a number of countries/languages.

## Requirements

* CiviCRM 6.21 or later, PHP 8.5
* Run `composer install --no-dev` in the extension directory. It installs [libphonenumber](https://github.com/giggsey/libphonenumber-for-php).

## Configuration

Settings are on the page "Administer / System Settings / Cividesk Normalize Settings" (`civicrm/admin/setting/normalize`). It needs the permission "administer normalize" or "administer CiviCRM".

Phone numbers without a country code belong to the default country of the localization settings.

## APIs

* `PhoneNumber.parse` (API4): parses a phone number (`phone`) for a region (`region`, default: the default country). Returns whether it is valid, its E.164, international and national formats, its type, and the number as normalize would save it. Other extensions use this instead of calling libphonenumber themselves.
* `Contact.normalizerange` (API3): normalizes the contacts with IDs from `from_contact_id` to `to_contact_id`, with their phones and addresses, `batch_size` contacts at a time. Returns one value per changed field (`contact_id`, `entity`, `id`, `field`, `old`, `new`). With `dry_run`, nothing is saved. Needs "administer CiviCRM".
* `Contact.normalize` (API3): returns the contacts in `values` with normalized names, without saving them.

## Development

Run `composer install` in the extension directory, then the tests with `CIVICRM_UF=UnitTests phpunit9`.
