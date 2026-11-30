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
 * UI Modifications related to showing the
 * two-line organisation name
 */

declare(strict_types = 1);

class CRM_Uimods_OrganisationName {

  /**
   * Adjust Contact create/edit form
   *
   * @param string $formName
   * @param CRM_Core_Form|object $form
   *
   * @return void
   */
  public static function buildFormHook($formName, &$form): void {
    $contact_type = CRM_Utils_Request::retrieveValue('ct', 'String');
    $contact_id   = CRM_Utils_Request::retrieveValue('cid', 'PositiveInt');
    if ($contact_id !== NULL) {
      // this is an update -> look up contact type
      $contact_type = civicrm_api3('Contact', 'getvalue', [
        'id' => $contact_id,
        'return' => 'contact_type',
      ]);
    }

    if ($contact_type === 'Organization' || (is_object($form) && ($form->_contactType ?? NULL) === 'Organization')) {
      $script = file_get_contents(__DIR__ . '/../../js/organisation_create.js');
      $script = str_replace('OGRNAME_ROW1', CRM_Uimods_Config::getOrgnameField(1), $script);
      $script = str_replace('OGRNAME_ROW2', CRM_Uimods_Config::getOrgnameField(2), $script);
      CRM_Core_Region::instance('page-footer')->add([
        'script' => $script,
      ]);
    }
  }

  /**
   * Adds additional fields for Organisation Name 1 + 2 to the quick edit form
   * This will be called for the CRM_Profile_Form_Edit form hook
   *
   * @param string $formName
   * @param CRM_Core_Form|object $form
   *
   * @return void
   */
  public static function buildFormHook_quickOrganisationCreate($formName, &$form): void {
    $form_fields = $form->_fields ?? NULL;
    if (!is_array($form_fields) || $form_fields === []) {
      // nothing to do here. We only watch out for organization quick create
      return;
    }
    if (!array_key_exists('organization_name', $form_fields)) {
      // nothing to do here. We only watch out for organization quick create
      return;
    }
    $script = file_get_contents(__DIR__ . '/../../js/organization_create_quick.js');
    $script = str_replace('OGRNAME_ROW1', CRM_Uimods_Config::getOrgnameField(1), $script);
    $script = str_replace('OGRNAME_ROW2', CRM_Uimods_Config::getOrgnameField(2), $script);
    CRM_Core_Region::instance('page-footer')->add([
      'script' => $script,
    ]);
  }

  /**
   * Adjust Contact Summary View
   *
   * @param CRM_Core_Page $page
   *
   * @return void
   */
  public static function pageRunHook($page): void {
    $orgname_group_id = CRM_Uimods_Config::getOrgnameGroupID();
    $script = file_get_contents(__DIR__ . '/../../js/organisation_name.js');
    $script = str_replace('ORGNAME_GROUP_ID', (string) $orgname_group_id, $script);
    CRM_Core_Region::instance('page-footer')->add([
      'script' => $script,
    ]);
  }

  /**
   * Recalculate organisation_name when either of the two-line name is edited
   *
   * @param string $op
   * @param int|string $groupID
   * @param int|string $entityID
   * @param array<string, mixed> $params
   *
   * @return void
   */
  public static function customHook($op, $groupID, $entityID, &$params): void {
    if ((int) $groupID === (int) CRM_Uimods_Config::getOrgnameGroupID()) {
      // re-calculate organisation name
      $custom_1_field = CRM_Uimods_Config::getOrgnameField(1);
      $custom_2_field = CRM_Uimods_Config::getOrgnameField(2);
      $values = civicrm_api3('Contact', 'getsingle', [
        'id'     => $entityID,
        'return' => "{$custom_1_field},{$custom_2_field},organization_name",
      ]);

      // render new name
      $new_name = trim(trim($values[$custom_1_field] ?? '') . ' ' . trim($values[$custom_2_field] ?? ''));
      if ($new_name !== ($values['organization_name'] ?? '')) {
        // store new name
        civicrm_api3('Contact', 'create', [
          'id' => $entityID,
          'organization_name' => $new_name,
        ]);
      }
    }
  }

}
