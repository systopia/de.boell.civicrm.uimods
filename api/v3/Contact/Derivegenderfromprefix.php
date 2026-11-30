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

/**
 * Derive the contact's gender from the prefix given
 *
 * @param array<string, mixed> $params
 *
 * @return array<string, mixed>
 */
// phpcs:ignore Generic.Metrics.CyclomaticComplexity.MaxExceeded, Generic.Metrics.CyclomaticComplexity.TooHigh
function civicrm_api3_contact_derivegenderfromprefix($params): array {
  // maximum number to be processed
  $max_count = (int) ($params['max_count'] ?? 500);

  $mapping = [
    'Female' => ['Frau'],
    'Male'   => ['Herr'],
  ];

  $gendersMap = _civicrm_api3_contact_derivegenderfromprefix_get_options_map('gender_id');
  $genders = [
    'Male'   => $gendersMap['männlich'] ?? $gendersMap['Male'] ?? NULL,
    'Female' => $gendersMap['weiblich'] ?? $gendersMap['Female'] ?? NULL,
  ];

  if ($genders['Male'] === NULL || $genders['Female'] === NULL) {
    return civicrm_api3_create_error("Gender 'männlich' or 'weiblich' could not be resolved.");
  }

  $prefixMap = _civicrm_api3_contact_derivegenderfromprefix_get_options_map('prefix_id');
  $prefix2gender = [];
  foreach ($mapping as $gender_name => $prefixes) {
    $gender_id = $genders[$gender_name];
    foreach ($prefixes as $prefix_label) {
      if (isset($prefixMap[$prefix_label])) {
        $prefix2gender[$prefixMap[$prefix_label]] = $gender_id;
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
 *
 * @param array<string, mixed> $params
 *
 * @return void
 */
function _civicrm_api3_contact_derivegenderfromprefix_spec(&$params): void {
  $params['max_count']['api.required'] = 0;
}

/**
 * Helper to build name/label to ID mapping for Contact field options.
 *
 * @param string $field
 *
 * @return array<string, int>
 */
function _civicrm_api3_contact_derivegenderfromprefix_get_options_map(string $field): array {
  $options = Civi::entity('Contact')->getOptions($field);
  $map = [];
  foreach ($options as $option) {
    if (($option['name'] ?? '') !== '') {
      $map[$option['name']] = (int) $option['id'];
    }
    if (($option['label'] ?? '') !== '') {
      $map[$option['label']] = (int) $option['id'];
    }
  }
  return $map;
}
