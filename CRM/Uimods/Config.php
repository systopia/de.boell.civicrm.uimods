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
 * Basic configuration values
 */
class CRM_Uimods_Config {

  /**
   * @var int|string|null
   */
  private static $orgname_group_id = NULL;

  /**
   * @var array<int|string, array<string, mixed>>|null
   */
  private static $orgname_fields = NULL;

  /**
   * @var int|string|null
   */
  private static $custom_employee_relation_id = NULL;

  /**
   * get the "geschäftlich" location type id
   *
   * @return int
   */
  public static function getBusinessLocationType(): int {
    return 8;
  }

  /**
   * get the emplyer relationship type id
   *
   * @return int|string
   */
  public static function getEmployerRelationshipID() {
    if (self::$custom_employee_relation_id === NULL) {
      $relationship_type = civicrm_api3('RelationshipType', 'getsingle', [
        'name_a_b' => 'Mitarbeiter_von',
        'return'   => 'id',
      ]);
      self::$custom_employee_relation_id = $relationship_type['id'];
    }
    return self::$custom_employee_relation_id;
  }

  /**
   * get the legacy employer relationship type id
   *
   * @return int
   */
  public static function getLegacyEmployerRelationshipID(): int {
    return 5;
  }

  /**
   * get CustomGroup ID of the orgnisation_names
   *
   * @return int|string
   */
  public static function getOrgnameGroupID() {
    if (self::$orgname_group_id === NULL) {
      $group = civicrm_api3('CustomGroup', 'getsingle', ['name' => 'organisation_name']);
      self::$orgname_group_id = $group['id'];
    }
    return self::$orgname_group_id;
  }

  /**
   * return the field name of the first field as
   * API parameter, i.e. "custom_xx"
   *
   * @param int|string $number only supposed to be 1 or 2
   *
   * @return string|null
   */
  public static function getOrgnameField($number): ?string {
    $fields = self::getOrgnameFields();
    foreach ($fields as $field) {
      if ($field['name'] === "organisation_name_{$number}") {
        return "custom_{$field['id']}";
      }
    }
    return NULL;
  }

  /**
   * get all the fields from the orgname field group
   *
   * @return array<int|string, array<string, mixed>>
   */
  public static function getOrgnameFields() {
    if (self::$orgname_fields === NULL) {
      $query = civicrm_api3('CustomField', 'get', [
        'custom_group_id' => self::getOrgnameGroupID(),
        'options'         => ['limit' => 0],
      ]);
      self::$orgname_fields = $query['values'];
    }
    return self::$orgname_fields;
  }

}
