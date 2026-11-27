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

/**
 * Derive the contact's gender from the prefix given
 */

declare(strict_types = 1);

function civicrm_api3_contact_derivegenderfromprefix($params): array {
  // maximum number to be processed
  $max_count = (int) ($params['max_count'] ?? 500);

  $mapping = [
    'Female' => ['Frau'],
    'Male'   => ['Herr'],
  ];

  $genders = [
    'Male'   => CRM_Legacycode_OptionGroup::getValue('gender', 'männlich', 'label'),
    'Female' => CRM_Legacycode_OptionGroup::getValue('gender', 'weiblich', 'label'),
  ];

  if (($genders['Male'] ?? '') === '' || ($genders['Female'] ?? '') === '') {
    return civicrm_api3_create_error("Gender 'männlich' or 'weiblich' could not be resolved.");
  }

  $prefix2gender = [];
  foreach ($mapping as $gender_name => $prefixes) {
    $gender_id = $genders[$gender_name];
    foreach ($prefixes as $prefix_label) {
      $prefix_id = CRM_Legacycode_OptionGroup::getValue('individual_prefix', $prefix_label, 'label');
      if ($prefix_id !== NULL && $prefix_id !== '') {
        $prefix2gender[$prefix_id] = $gender_id;
      }
    }
  }

  if ($prefix2gender === []) {
    return civicrm_api3_create_error('None of the prefixes could be resolved.');
  }

  // create a query to find the contacts affected
  $gender_clauses = [];
  foreach ($prefix2gender as $prefix_id => $gender_id) {
    $gender_clauses[] = "prefix_id = {$prefix_id} AND (gender_id != {$gender_id} OR gender_id IS NULL)";
  }
  $gender_clause_sql = '((' . implode(') OR (', $gender_clauses) . '))';

  $contact_query = "
  SELECT  id, prefix_id
  FROM    civicrm_contact
  WHERE   is_deleted = 0
    AND   contact_type = 'Individual'
    AND {$gender_clause_sql}
    LIMIT $max_count
  ";
  $affected_contact = CRM_Core_DAO::executeQuery($contact_query);

  // now collect every one of them into a set of changes
  $changes = [];
  while ($affected_contact->fetch()) {
    if (isset($prefix2gender[$affected_contact->prefix_id])) {
      $changes[] = [
        'id'        => $affected_contact->id,
        'gender_id' => $prefix2gender[$affected_contact->prefix_id],
      ];
    }
  }

  // now execute
  foreach ($changes as $change) {
    civicrm_api3('Contact', 'create', $change);
  }

  return civicrm_api3_create_success(count($changes));
}

/**
 * API3 action specs
 */
function _civicrm_api3_contact_derivegenderfromprefix_spec(&$params): void {
  $params['max_count']['api.required'] = 0;
}
