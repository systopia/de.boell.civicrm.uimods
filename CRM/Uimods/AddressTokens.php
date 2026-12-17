<?php
/**
 * -------------------------------------------------------+
 * | HBS UI Modififications                                 |
 * | Copyright (C) 2017 SYSTOPIA                            |
 * | Author: B. Endres (endres@systopia.de)                 |
 * | http://www.systopia.de/                                |
 * +--------------------------------------------------------+
 * | This program is released as free software under the    |
 * | Affero GPL license. You can redistribute it and/or     |
 * | modify it under the terms of this license which you    |
 * | can read by viewing the included agpl.txt or online    |
 * | at www.gnu.org/licenses/agpl.html. Removal of this     |
 * | copyright header is strictly prohibited without        |
 * | written permission from the original author(s).        |
 * +--------------------------------------------------------
 */

declare(strict_types = 1);

class CRM_Uimods_AddressTokens {

  /**
   * Handles civicrm_tokens hook
   *
   * @param array<string, mixed> $tokens
   *
   * @return void
   *
   * @see https://docs.civicrm.org/dev/en/master/hooks/hook_civicrm_tokens
   */
  public static function addTokens(&$tokens): void {
    // add tokens for primary addresses (HBS-4943)
    $tokens['Address']['Address.address_master']   = 'Name Master';
    $tokens['Address']['Address.address_master_1'] = 'Name Master (Zeile 1)';
    $tokens['Address']['Address.address_master_2'] = 'Name Master (Zeile 2)';

    // add special country token (HBS-4944)
    $tokens['Address']['Address.address_country_int'] = 'International Country';

    // add tokens for other location types
    $location_type_map = self::getLocationTypeMap();
    $new_tokens = [];
    foreach ($location_type_map as $location_type_id => $section_name) {

      // address tokens
      $new_tokens["{$section_name}.{$location_type_id}_street_address"]         = 'Strassenname';
      $new_tokens["{$section_name}.{$location_type_id}_supplemental_address_1"] = 'Adresszusatz 1';
      $new_tokens["{$section_name}.{$location_type_id}_supplemental_address_2"] = 'Adresszusatz 2';
      $new_tokens["{$section_name}.{$location_type_id}_postal_code"]            = 'Postleitzahl';
      $new_tokens["{$section_name}.{$location_type_id}_city"]                   = 'Stadt';
      $new_tokens["{$section_name}.{$location_type_id}_country"]                = 'Land';

      // extra tokens
      $new_tokens["{$section_name}.{$location_type_id}_master"]                 = 'Name Master';
      $new_tokens["{$section_name}.{$location_type_id}_master_1"]               = 'Name Master (Zeile 1)';
      $new_tokens["{$section_name}.{$location_type_id}_master_2"]               = 'Name Master (Zeile 2)';

      // store results
      $tokens["{$section_name}"] = $new_tokens;
    }
  }

  /**
   * Handles civicrm_tokenValues hook
   *
   * @param array<int, array<string, mixed>> $values
   *   array of values, keyed by contact id
   * @param list<int> $cids
   *   array of contactIDs that the system needs values for.
   * @param CRM_Core_DAO|string|null $job
   *   the job_id
   * @param array<string, mixed> $tokens
   *   tokens used in the mailing - use this to check whether a token is being used
   *   and avoid fetching data for unneeded tokens
   * @param string|null $context
   *   the class name
   *
   * @return void
   *
   * @see https://docs.civicrm.org/dev/en/master/hooks/hook_civicrm_tokenValues
   */
  // phpcs:ignore Generic.Metrics.NestingLevel.TooHigh, Generic.Metrics.CyclomaticComplexity.MaxExceeded
  public static function tokenValues(&$values, $cids, $job = NULL, $tokens = [], $context = NULL): void {
    // extract contact_ids
    if (is_string($cids)) {
      $contact_ids = explode(',', $cids);
    }
    elseif (isset($cids['contact_id'])) {
      $contact_ids = [$cids['contact_id']];
    }
    elseif (is_array($cids)) {
      $contact_ids = $cids;
    }
    else {
      error_log('Cannot interpret cids: ' . json_encode($cids));
      return;
    }
    $contact_ids = array_map('intval', $contact_ids);

    // load our mapping
    $location_type_map = array_flip(self::getLocationTypeMap());

    foreach ($tokens as $token_class => $token_list) {
      if (isset($location_type_map[$token_class])) {
        $location_type_id = $location_type_map[$token_class];
        $includes_master_tokens = self::includesMasterTokens($token_list);
        $location_type_addresses = self::loadAddresses($contact_ids, $location_type_id, $includes_master_tokens);
        foreach ($contact_ids as $contact_id) {
          if (isset($location_type_addresses[$contact_id])) {
            $address = $location_type_addresses[$contact_id];
            foreach ($token_list as $token) {
              $field = substr($token, strlen((string) $location_type_id) + 1);
              $values[$contact_id]["{$token_class}.{$token}"] = $address[$field];
            }
          }
          else {
            // this guy doesn't have this address
            foreach ($token_list as $token) {
              $values[$contact_id]["{$token_class}.{$token}"] = '';
            }
          }
        }
      }
      elseif ($token_class === 'Address') {
        // add tokens for primary addresses (HBS-4943)
        if (self::includesMasterTokens($token_list) || self::includesIntlToken($token_list)) {
          $addresses = self::loadAddresses($contact_ids, NULL, TRUE);
          foreach ($contact_ids as $contact_id) {
            if (!isset($addresses[$contact_id])) {
              // this contact has no address
              continue;
            }
            $address = $addresses[$contact_id];
            foreach ($token_list as $token) {
              switch ($token) {
                case 'address_country_int':
                  // add special country token (HBS-4944)
                  if (isset($address['country_id'])
                    && $address['country_id'] !== ''
                    && (int) $address['country_id'] !== 1082
                  ) {
                    // this is an international (not German) country
                    $values[$contact_id]["{$token_class}.{$token}"] = CRM_Core_PseudoConstant::country(
                      $address['country_id']
                    );
                  }
                  else {
                    $values[$contact_id]["{$token_class}.{$token}"] = '';
                  }
                  break;

                case 'address_master':
                  $values[$contact_id]["{$token_class}.{$token}"] = $address['master'] ?? '';
                  break;

                case 'address_master_1':
                  $values[$contact_id]["{$token_class}.{$token}"] = $address['master_1'] ?? '';
                  break;

                case 'address_master_2':
                  $values[$contact_id]["{$token_class}.{$token}"] = $address['master_2'] ?? '';
                  break;

                default:
                  break;
              }
            }
          }
        }
      }
    }
  }

  /**
   * just check if the token list includes tokens that
   * require loading the master contact (address sharing)
   *
   * @param array<string> $token_list
   *
   * @return bool
   */
  protected static function includesMasterTokens($token_list): bool {
    foreach ($token_list as $token) {
      if (strstr($token, 'master')) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * just check if the token list includes the
   * "International Country" token
   *
   * @param array<string> $token_list
   *
   * @return bool
   */
  protected static function includesIntlToken($token_list): bool {
    foreach ($token_list as $token) {
      if ('address_country_int' === substr($token, (strlen($token) - 19))) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * loads all addresses with a given type for the contact list
   * If $load_master is true, the fields 'master', 'master_1' and 'master_2' will be popuplated
   *
   * @param array<int|string> $contact_ids
   * @param int|string|null $location_type_id
   * @param bool $load_master
   *
   * @return array<int|string, array<string, mixed>>
   */
  // phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
  protected static function loadAddresses($contact_ids, $location_type_id, $load_master = FALSE): array {
    // TODO: cache?

    // compile query
    $query_parameters = [
      'contact_id'       => ['IN' => $contact_ids],
      // phpcs:ignore Generic.Files.LineLength.TooLong
      'return'           => 'street_address,supplemental_address_1,supplemental_address_2,postal_code,city,country_id,master_id,contact_id',
      'options'          => ['limit' => 0],
    ];
    if ($location_type_id !== NULL && $location_type_id !== '') {
      $query_parameters['location_type_id'] = $location_type_id;
    }
    else {
      $query_parameters['is_primary'] = 1;
    }
    $query = civicrm_api3('Address', 'get', $query_parameters);

    // index by contact
    $contactId_2_address = [];
    $contactId_2_masterAddressId  = [];
    foreach ($query['values'] as $address) {
      $contactId_2_address[$address['contact_id']] = $address;
      if (isset($address['master_id']) && $address['master_id'] !== '') {
        $contactId_2_masterAddressId[$address['contact_id']] = $address['master_id'];
      }
    }

    // add master information if requested
    // TODO: speed up with SQL?
    if ($load_master && $contactId_2_masterAddressId !== []) {
      // step 1: load all master addresses
      $master_query = civicrm_api3('Address', 'get', [
        'id'         => ['IN' => array_values($contactId_2_masterAddressId)],
        'return'     => 'id,contact_id',
        'sequential' => 0,
        'options'    => ['limit' => 0],
      ]);
      $contactId_2_masterContactId = [];
      foreach ($contactId_2_masterAddressId as $contact_id => $master_id) {
        if (isset($master_query['values'][$master_id]['contact_id'])) {
          $contactId_2_masterContactId[$contact_id] = $master_query['values'][$master_id]['contact_id'];
        }
      }

      // step 2: load all master contacts and set values in $contactId_2_address
      $orgname_line_1 = CRM_Uimods_Config::getOrgnameField(1);
      $orgname_line_2 = CRM_Uimods_Config::getOrgnameField(2);
      $master_contactquery = civicrm_api3('Contact', 'get', [
        'id'         => ['IN' => array_values($contactId_2_masterContactId)],
        'sequential' => 0,
        'return'     => "display_name,{$orgname_line_1},{$orgname_line_2}",
        'options'    => ['limit' => 0],
      ]);
      foreach ($contactId_2_masterContactId as $contact_id => $master_contact_id) {
        $master_contact = $master_contactquery['values'][$master_contact_id];
        $contactId_2_address[$contact_id]['master']   = $master_contact['display_name'] ?? '';
        $contactId_2_address[$contact_id]['master_1'] = $master_contact[$orgname_line_1] ?? '';
        $contactId_2_address[$contact_id]['master_2'] = $master_contact[$orgname_line_2] ?? '';
      }
    }

    return $contactId_2_address;
  }

  /**
   * get a unique map location_type_id => token class name
   *
   * @return array<int|string, string>
   */
  public static function getLocationTypeMap(): array {
    $location_type_map = [];
    $location_types = civicrm_api3('LocationType', 'get', [
      'is_active'     => 1,
      'options.limit' => 0,
      'return'        => 'display_name,name',
    ]);
    foreach ($location_types['values'] as $location_type) {
      $preferred_name = 'Adresse_' . $location_type['display_name'];
      // token class does not allow any special characters (except '_')
      $preferred_name = preg_replace('#ä#', 'ae', $preferred_name);
      $preferred_name = preg_replace('#ü#', 'ue', $preferred_name);
      $preferred_name = preg_replace('#ö#', 'oe', $preferred_name);
      $preferred_name = preg_replace('#[^\w]#', '_', $preferred_name);
      $actual_name = $preferred_name;
      while (in_array($actual_name, $location_type_map, TRUE)) {
        // name already exists -> just extend
        $actual_name = $actual_name . '_';
      }
      $location_type_map[$location_type['id']] = $actual_name;
    }
    return $location_type_map;
  }

}
