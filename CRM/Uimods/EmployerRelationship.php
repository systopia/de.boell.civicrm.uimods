<?php
/*-------------------------------------------------------+
| HBS UI Modififications                                 |
| Copyright (C) 2017 SYSTOPIA                            |
| Author: B. Endres (endres@systopia.de)                 |
| http://www.systopia.de/                                |
+--------------------------------------------------------+
| This program is released as free software under the    |
| Affero GPL license. You can redistribute it and/or     |
| modify it under the terms of this license which you    |
| can read by viewing the included agpl.txt or online    |
| at www.gnu.org/licenses/agpl.html. Removal of this     |
| copyright header is strictly prohibited without        |
| written permission from the original author(s).        |
+--------------------------------------------------------*/

declare(strict_types = 1);

/**
 * Implements special treatment of the employer relationship
 * in association with shared addresses
 */
class CRM_Uimods_EmployerRelationship {

  /**
   * @var bool
   */
  protected static $_currently_edited_address_relevant = FALSE;

  /**
   * @var int|string|null
   */
  protected static $_currently_editing_contact_id = NULL;

  /**
   * @var string|null
   */
  protected static ?string $_currently_editing_address_location_type = NULL;

  /**
   * Find out wheter this address change is relevant
   *
   * @param string $op
   * @param int|string|null $id
   * @param array<string, mixed> $params
   *
   * @return void
   */
  public static function handleAddressPre($op, $id, $params): void {
    $master_id_changed      = FALSE;
    $business_location_type = FALSE;

    if (in_array($op, ['edit', 'create', 'delete'], TRUE)) {
      // copy params
      $address = $params;
      // check if attributes are missing
      if ($id !== NULL && $id !== '' && (!isset($address['master_id'])
          || ($address['contact_id'] ?? '') === ''
          || ($address['location_type_id'] ?? '') === '')
      ) {
        // load address and fill attributes
        $address = civicrm_api3('Address', 'getsingle', [
          'id'     => $id,
          'return' => 'contact_id,master_id,location_type_id',
        ]);
      }

      // store the contact_id
      if (isset($address['contact_id']) && $address['contact_id'] !== '') {
        self::$_currently_editing_contact_id = $address['contact_id'];
      }
      else {
        error_log('de.boell.civicrm.uimods: Unexpected preHook data! Contact author.');
        self::$_currently_editing_contact_id = NULL;
      }

      // this change is relevant, if master_id is changed
      if ((isset($address['master_id']) && $address['master_id'] !== '')
        || (isset($params['master_id']) && $params['master_id'] !== '')
      ) {
        $master_id_changed = TRUE;
      }
      else {
        $master_id_changed = FALSE;
      }

      // store the address type
      if (isset($address['location_type_id'])
        && $address['location_type_id'] !== ''
      ) {
        if ((int) $address['location_type_id'] === CRM_Uimods_Config::getBusinessLocationType()
            || (int) ($params['location_type_id'] ?? 0) === CRM_Uimods_Config::getBusinessLocationType()) {
          $business_location_type = TRUE;
        }
        else {
          $business_location_type = FALSE;
        }
      }
      else {
        error_log('de.boell.civicrm.uimods: Unexpected preHook data! Contact author.');
        self::$_currently_editing_address_location_type = 'UNKNOWN';
      }
    }

    // mark this edit as relevant if either is involved (just to be safe)
    self::$_currently_edited_address_relevant = $business_location_type || $master_id_changed;
  }

  /**
   * Trigger relationship sync if this was a relevant change
   *
   * @param string $op
   * @param int|string|null $objectId
   * @param object|array<string, mixed>|null $objectRef
   *
   * @return void
   */
  public static function handleAddressPost($op, $objectId, $objectRef): void {
    // if a relevant address has been manipulated, trigger sync!
    if (self::$_currently_edited_address_relevant) {
      self::$_currently_edited_address_relevant = FALSE;
      self::synchroniseEmployerRelationships(self::$_currently_editing_contact_id);
    }
  }

  /**
   * check if we maybe want to delete this realtionship
   *
   * @param string $op
   * @param int|string|null $objectId
   * @param array<string, mixed> $params
   *
   * @return void
   *
   * @see https://projekte.systopia.de/redmine/issues/5193
   */
  public static function handleRelationshipPre($op, $objectId, $params): void {
    // nothing to do
  }

  /**
   * check if we maybe want to delete this realtionship
   *
   * @param string $op
   * @param int|string|null $objectId
   * @param object|array<string, mixed>|null $objectRef
   *
   * @return void
   *
   * @see https://projekte.systopia.de/redmine/issues/5193
   */
  public static function handleRelationshipPost($op, $objectId, $objectRef): void {
    if ($op !== 'delete'
      && $objectId !== NULL
      && $objectId !== ''
      && is_object($objectRef)
      && (int) ($objectRef->relationship_type_id ?? 0) === CRM_Uimods_Config::getLegacyEmployerRelationshipID()
    ) {
      civicrm_api3('Relationship', 'delete', ['id' => $objectId]);
    }
  }

  /**
   * Make sure the relations reflect the current address sharing status
   *
   * @param int|string|null $contact_id
   *
   * @return void
   */
  // phpcs:ignore Generic.Metrics.NestingLevel.TooHigh, Generic.Metrics.CyclomaticComplexity.MaxExceeded
  public static function synchroniseEmployerRelationships($contact_id): void {
    if ($contact_id === NULL || $contact_id === '' || $contact_id === 0) {
      error_log("de.boell.civicrm.uimods: Couldn't access contact_id! Contact author.");
      return;
    }

    $relationships_changed = FALSE;

    // first: consolidate relationships (i.e. system has created multiple)
    // $relationships = self::consolidateRelationships($contact_id);

    // load relationships
    $relationships = civicrm_api3('Relationship', 'get', [
      'contact_id_a'         => $contact_id,
      'relationship_type_id' => CRM_Uimods_Config::getEmployerRelationshipID(),
      'return'               => 'contact_id_b,is_active,end_date,start_date',
      'sequential'           => 0,
      'option.limit'         => 0,
    ])['values'];

    // load all addresses
    $addresses = civicrm_api3('Address', 'get', [
      'contact_id'       => $contact_id,
      'location_type_id' => CRM_Uimods_Config::getBusinessLocationType(),
      'master_id'        => ['IS NOT NULL' => 1],
      'return'           => 'master_id',
      'sequential'       => 0,
      'option.limit'     => 0,
    ])['values'];

    // load masters addresses
    $contact_employer_id = '';
    $master_id_to_contact_id = [];
    $master_address_ids = [];
    foreach ($addresses as $address) {
      if (isset($address['master_id']) && $address['master_id'] !== '') {
        $master_address_ids[] = $address['master_id'];
      }
    }
    if ($master_address_ids !== []) {
      $master_addresses = civicrm_api3('Address', 'get', [
        'id'           => ['IN' => $master_address_ids],
        'return'       => 'id,contact_id',
        'option.limit' => 0,
      ])['values'];
      foreach ($master_addresses as $master_address) {
        $master_id_to_contact_id[$master_address['id']] = $master_address['contact_id'];
      }
    }

    // NOW: synchronise
    foreach ($addresses as $address) {
      // first: find an existing relation
      $connected_relationship = NULL;
      $employer_id = $master_id_to_contact_id[$address['master_id']];
      if (!$employer_id) {
        error_log('de.boell.civicrm.uimods: LOOKUP ERROR! Contact author');
        continue;
      }

      // find a matching active relationship
      foreach ($relationships as $relationship) {
        if (!$relationship['is_active']) {
          continue;
        }

        if ((int) $relationship['contact_id_b'] === (int) $employer_id) {
          $connected_relationship = $relationship;
          $contact_employer_id = $employer_id;
          break;
        }
      }

      if ($connected_relationship) {
        // we found one...
        unset($relationships[$connected_relationship['id']]);

      }
      else {
        // we need to make sure there is an active one
        try {
          $today = date('Y-m-d');
          $relationships_changed = TRUE;

          // but first: check if there isn't an inactive one
          $existing = NULL;
          foreach ($relationships as $relationship) {
            if ((int) $relationship['contact_id_b'] === (int) $employer_id) {
              $start_date = ($relationship['start_date'] ?? '') === '' ?
                '0000-00-00' :
                date('Y-m-d', strtotime($relationship['start_date']));
              $end_date   = ($relationship['end_date'] ?? '') === '' ?
                '9999-99-99' :
                date('Y-m-d', strtotime($relationship['end_date']));
              if ($start_date <= $today && $end_date >= $today) {
                // we found a match
                $existing = $relationship;
                break;
              }
            }
          }

          if (isset($existing['id']) && $existing['id'] !== '') {
            // there is one: simply set to active again
            civicrm_api3('Relationship', 'create', [
              'id'        => $existing['id'],
              'is_active' => '1',
              'end_date'  => '',
            ]);
            $contact_employer_id = $employer_id;

          }
          else {
            $new_relationship_data = [
              'contact_id_a'         => $contact_id,
              'contact_id_b'         => $employer_id,
              'relationship_type_id' => CRM_Uimods_Config::getEmployerRelationshipID(),
              'is_active'            => '1',
              'start_date'           => date('YmdHis'),
            ];
            $contact_employer_id = $employer_id;
            civicrm_api3('Relationship', 'create', $new_relationship_data);
          }
        }
        catch (Exception $e) {
          // @ignoreException
          error_log("de.boell.civicrm.uimods: Couldn't create/reactivate - " . $e->getMessage());
        }
      }
    } // END address loop

    // now, for all remaining active relationships we couldn't find a current address
    //  -> those need to be deactivated
    foreach ($relationships as $relationship) {
      if (!$relationship['is_active']) {
        continue;
      }

      try {
        $relationships_changed = TRUE;
        civicrm_api3('Relationship', 'create', [
          'id'        => $relationship['id'],
          'is_active' => '0',
          'end_date'  => date('YmdHis'),
        ]);
      }
      catch (Exception $e) {
        // @ignoreException
        error_log("de.boell.civicrm.uimods: Couldn't end relationship - " . $e->getMessage());
      }
    }

    // finally: set/remove employer_id
    civicrm_api3('Contact', 'create', [
      'id'          => $contact_id,
      'employer_id' => $contact_employer_id,
    ]);
  }

  /**
   * Generate the HTML content for the "employer" field
   *
   * @param int|string|null $contact_id
   *
   * @return string
   */
  public static function getCurrentEmployerHTML($contact_id): string {
    if ($contact_id === NULL || $contact_id === '' || $contact_id === 0) {
      return '';
    }

    // load all active relationships
    $relationships = civicrm_api3('Relationship', 'get', [
      'contact_id_a'         => $contact_id,
      'relationship_type_id' => CRM_Uimods_Config::getEmployerRelationshipID(),
      'return'               => 'contact_id_b',
      'is_active'            => 1,
      'sequential'           => 1,
      'option.limit'         => 0,
    ])['values'];

    // load related contacts' display name
    $contact_list = [];
    foreach ($relationships as $realtionship) {
      $contact_list[] = $realtionship['contact_id_b'];
    }
    if ($contact_list !== []) {
      $contacts = civicrm_api3('Contact', 'get', [
        'id'           => ['IN' => $contact_list],
        'return'       => 'display_name',
        'sequential'   => 0,
        'option.limit' => 0,
      ])['values'];

      $employers = [];
      foreach ($relationships as $relationship) {
        $link = CRM_Utils_System::url(
          'civicrm/contact/view',
          'reset=1&cid=' . $relationship['contact_id_b'],
          TRUE
        );
        $name = $contacts[$relationship['contact_id_b']]['display_name'];
        $employers[] = "<a href=\"{$link}\" title=\"Aktuelle/n Arbeitgeber/in anzeigen\">{$name}</a>";
      }

      return implode(', ', $employers);
    }
    else {
      return '';
    }
  }

  /**
   * make sure there are no duplicate relationships,
   *  e.g. created by CiviCRM's brilliant address sharing algorithm
   *
   * @param int|string $contact_id
   *
   * @return array<int|string, array<string, mixed>> consolidated relationships
   * @deprecated
   */
  protected static function consolidateRelationships($contact_id): array {
    // load all relationships
    $relationships = civicrm_api3('Relationship', 'get', [
      'contact_id_a'         => $contact_id,
      'relationship_type_id' => CRM_Uimods_Config::getEmployerRelationshipID(),
      'return'               => 'contact_id_b,is_active,end_date,start_date',
      'sequential'           => 1,
      'option.limit'         => 0,
    ])['values'];

    // sort into categories
    $cat2relationships = [];
    foreach ($relationships as $relationship) {
      $category = "{$relationship['is_active']}-{$relationship['contact_id_b']}";
      $cat2relationships[$category][] = $relationship;
    }

    // consolidate multiple ones
    foreach (array_keys($cat2relationships) as $category) {
      $relationships = $cat2relationships[$category];
      if (count($relationships) > 1) {
        $cat2relationships[$category] = self::consolidateRelationshipTuple($relationships);
      }
    }

    // now: return in indexed set of relationships
    $all_relationships = [];
    foreach ($cat2relationships as $category => $relationships) {
      foreach ($relationships as $relationship) {
        if ($relationship['is_active']) {
          $all_relationships[$relationship['id']] = $relationship;
        }
      }
    }
    return $all_relationships;
  }

  /**
   * @param array<int|string, array<string, mixed>> $relationships
   *
   * @return array<int|string, array<string, mixed>>
   *
   * @deprecated
   */
  protected static function consolidateRelationshipTuple($relationships) {
    if (count($relationships) > 1) {
      error_log('MULTIPLE RELATIONSHIP DETECTED!');
      foreach ($relationships as $relationship) {
        error_log(json_encode($relationship));
      }
    }

    // TODO: implement?

    return $relationships;
  }

}
