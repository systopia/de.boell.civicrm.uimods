<?php
/*-------------------------------------------------------+
| HBS UI Modififications                                 |
| Copyright (C) 2017 SYSTOPIA                            |
| Author: B. Endres (endres@systopia.de)                 |
| Author: P. Batroff (batroff@systopia.de)               |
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

require_once 'uimods.civix.php';

/**
 * Hook implementation: hook_civicrm_pre().
 *
 * @param string $op
 * @param string $objectName
 * @param int|string|null $id
 * @param array<string, mixed> $params
 *
 * @return void
 */
function uimods_civicrm_pre($op, $objectName, $id, &$params) {
  if ($objectName === 'Address') {
    CRM_Uimods_EmployerRelationship::handleAddressPre($op, $id, $params);
  }
  elseif ($objectName === 'Relationship') {
    CRM_Uimods_EmployerRelationship::handleRelationshipPre($op, $id, $params);
  }
  elseif ($objectName === 'Mailing') {
    CRM_Uimods_MailingPermission::check($op, $objectName, $id, $params);
  }
}

/**
 * Hook implementation: hook_civicrm_post().
 *
 * @param string $op
 * @param string $objectName
 * @param int|string|null $objectId
 * @param object|array<string, mixed>|null $objectRef
 *
 * @return void
 */
function uimods_civicrm_post($op, $objectName, $objectId, &$objectRef) {
  if ($objectName === 'Address') {
    CRM_Uimods_EmployerRelationship::handleAddressPost($op, $objectId, $objectRef);
  }
  elseif ($objectName === 'Relationship') {
    CRM_Uimods_EmployerRelationship::handleRelationshipPost($op, $objectId, $objectRef);
  }
}

/**
 * Hook implementation: hook_civicrm_custom().
 *
 * If custom organisation name is changed -> update organization_name
 *
 * @param string $op
 * @param int|string $groupID
 * @param int|string $entityID
 * @param array<string, mixed> $params
 *
 * @return void
 */
function uimods_civicrm_custom($op, $groupID, $entityID, &$params) {
  if ($op === 'edit') {
    CRM_Uimods_OrganisationName::customHook($op, $groupID, $entityID, $params);
  }
}

/**
 * Hook implementation: hook_civicrm_permission().
 *
 * Define permissions
 *
 * @param array<string, mixed> $permissions
 *
 * @return void
 */
function uimods_civicrm_permission(&$permissions) {
  CRM_Uimods_MailingPermission::specify($permissions);
}

/**
 * Hook implementation: hook_civicrm_pageRun().
 *
 * Inject JS code adjusting summary view
 *
 * @param CRM_Core_Page $page
 *
 * @return void
 */
function uimods_civicrm_pageRun(&$page) {
  /** @var string|null $page_name */
  $page_name = $page->getVar('_name');
  switch ($page_name) {
    case 'CRM_Contact_Page_View_Summary':
      CRM_Uimods_OrganisationName::pageRunHook($page);
      CRM_Uimods_MinorChanges::pageRunHook($page);
      break;

    case 'Civi\\Angular\\Page\\Main':
      CRM_Uimods_MinorChanges::editTokens();
      break;
  }
}

/**
 * Hook implementation: hook_civicrm_buildForm().
 *
 * @param string $formName
 * @param CRM_Core_Form $form
 *
 * @return void
 */
// phpcs:ignore Generic.Metrics.CyclomaticComplexity.TooHigh
function uimods_civicrm_buildForm($formName, &$form) {
  switch ($formName) {
    case 'CRM_Contact_Form_Contact':
      CRM_Uimods_OrganisationName::buildFormHook($formName, $form);
      CRM_Uimods_MinorChanges::buildFormHook($formName, $form);
      break;

    // TODO: more forms to come here, tokens are everywhere!
    case 'CRM_Contact_Form_Task_PDF':
    case 'CRM_Contact_Form_Task_Email':
      CRM_Uimods_MinorChanges::editTokens();
      break;

    case 'CRM_Contact_Form_Inline_ContactInfo':
    case 'CRM_Contact_Form_Inline_CommunicationPreferences':
      CRM_Uimods_MinorChanges::buildFormHook_InlineEdit();
      break;

    case 'CRM_Contact_Form_Task_AddToGroup':
      if (!CRM_Core_Permission::check('edit groups')) {
        CRM_Core_Region::instance('page-footer')->add([
          'script' => file_get_contents(__DIR__ . '/js/task_addtogroup_mods.js'),
        ]);
      }
      break;

    case 'CRM_Mailing_Form_Search':
      // TODO: call Javascript to remove 'Rundschreiben ist archiviert' option von der Suche
      CRM_Uimods_MailingSearch::removeIsArchiveSearchOption();
      break;

    case 'CRM_Event_Form_Participant':
      require_once 'CRM/Uimods/ParticipantForm.php';
      CRM_Uimods_ParticipantForm::buildFormHook($formName, $form);
      break;

    // "Quick contact add Oraganisation (5680)
    case 'CRM_Profile_Form_Edit':
      CRM_Uimods_OrganisationName::buildFormHook_quickOrganisationCreate($formName, $form);
      break;

    case 'CRM_Event_Form_Search':
      CRM_Uimods_MinorChanges::build_search_form_hook();
      break;

    case 'CRM_Report_Form_Event_ParticipantListing':
      CRM_Uimods_MinorChanges::buildFormHook_reportMenu();
      break;

    case 'CRM_Contact_Form_Merge':
      CRM_Uimods_MergeAssistant::injectMergeWarnings($form);
      break;

    case 'CRM_Admin_Form_ScheduleReminders':
      CRM_Uimods_AdminScheduleReminders::createUserWarning($formName, $form);

    case 'Civi\Angular\Page\Main':
    default:
      break;
  }
}

/**
 * Hook implementation: hook_civicrm_validateForm().
 *
 * @param string $formName
 * @param array<string, mixed> $fields
 * @param array<string, mixed> $files
 * @param CRM_Core_Form $form
 * @param array<string, mixed> $errors
 *
 * @return void
 */
function uimods_civicrm_validateForm($formName, &$fields, &$files, &$form, &$errors): void {
  if ($formName === 'CRM_Admin_Form_ScheduleReminders') {
    CRM_Uimods_AdminScheduleReminders::validate_reminder($fields, $files, $form, $errors);
  }
}

/**
 * Hook implementation: hook_civicrm_tokens().
 *
 * New Tokens
 *
 * @param array<string, mixed> $tokens
 *
 * @return void
 */
function uimods_civicrm_tokens(&$tokens): void {
  CRM_Uimods_NameTokens::addTokens($tokens);
  CRM_Uimods_AddressTokens::addTokens($tokens);
  CRM_Uimods_OtherTokens::addTokens($tokens);
}

/**
 * Hook implementation: hook_civicrm_tokenValues().
 *
 * New Tokens
 *
 * @param array<int|string, array<string, mixed>> $values
 * @param array<int|string>|array<string, mixed>|int|string|null $cids
 * @param CRM_Core_DAO|string|null $job
 * @param array<string, mixed> $tokens
 * @param string|null $context
 *
 * @return void
 */
function uimods_civicrm_tokenValues(&$values, $cids, $job = NULL, $tokens = [], $context = NULL): void {
  CRM_Uimods_NameTokens::tokenValues($values, $cids, $job, $tokens, $context);
  CRM_Uimods_AddressTokens::tokenValues($values, $cids, $job, $tokens, $context);
  CRM_Uimods_OtherTokens::tokenValues($values, $cids, $job, $tokens, $context);
}

/**
 * Hook implementation: hook_civicrm_apiWrappers().
 *
 * API Wrapper
 *
 * @param array<int, object> $wrappers
 * @param array<string, mixed> $apiRequest
 *
 * @return void
 */
function uimods_civicrm_apiWrappers(&$wrappers, $apiRequest): void {
  if (class_exists('CRM_Gdprx_ConsentApiWrapper')) {
    if ($apiRequest['entity'] === 'RemoteRegistration' && $apiRequest['action'] === 'register') {
      $wrappers[] = new CRM_Gdprx_ConsentApiWrapper(
        'RemoteRegistration',
        'register',
        'Anmeldung Veranstaltung',
        'Double-opt-in',
        'request::consent_note');

    }
    elseif ($apiRequest['entity'] === 'RemoteGroup' && $apiRequest['action'] === 'subscribe') {
      $wrappers[] = new CRM_Gdprx_ConsentApiWrapper(
        'RemoteGroup',
        'subscribe',
        'Anmeldung Gruppe',
        'Double-opt-in',
        'request::consent_note',
        'now',
        'reply::id'
          );
    }
  }
}

/**
 * Hook implementation: hook_civicrm_config().
 *
 * @param CRM_Core_Config $config
 *
 * @return void
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_config
 */
function uimods_civicrm_config(&$config): void {
  _uimods_civix_civicrm_config($config);
}

/**
 * Hook implementation: hook_civicrm_install().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_install
 */
function uimods_civicrm_install(): void {
  _uimods_civix_civicrm_install();
}

/**
 * Hook implementation: hook_civicrm_enable().
 *
 * @link http://wiki.civicrm.org/confluence/display/CRMDOC/hook_civicrm_enable
 */
function uimods_civicrm_enable(): void {
  _uimods_civix_civicrm_enable();

  require_once 'CRM/Uimods/CustomData.php';
  $customData = new CRM_Uimods_CustomData('de.boell.civicrm.uimods');
  $customData->syncCustomGroup(__DIR__ . '/resources/custom_group_contact_extra.json');
  $customData->syncCustomGroup(__DIR__ . '/resources/custom_group_organisationsname.json');
}

/**
 * Hook implementation: hook_civicrm_alterMailParams().
 *
 * @param array<string, mixed> $params
 * @param string|null $context
 *
 * @return void
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_alterMailParams/
 */
function uimods_civicrm_alterMailParams(&$params, $context): void {
  // strip email 'toName' in mass mailings (see HBS-6300)
  if ($context === 'civimail' || $context === 'flexmailer') {
    if (isset($params['toName'])) {
      $params['toName'] = '';
    }
  }
}

/**
 * Hook implementation: hook_civicrm_links().
 *
 * @param string $op
 * @param string $objectName
 * @param int|string|null $objectId
 * @param array<int|string, array<string, mixed>> $links
 * @param int|null $mask
 * @param array<string, mixed>|null $values
 *
 * @return void
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_links
 */
function uimods_civicrm_links($op, $objectName, $objectId, &$links, &$mask, &$values): void {
  // remove 'Delete' links in scheduled i.e. (non-archived) mailings, see #11961
  if ($op === 'view.mailing.browse.scheduled') {
    foreach (array_keys($links) as $link_key) {
      if (isset($links[$link_key]['qs'])
        && $links[$link_key]['qs'] !== ''
        && strstr($links[$link_key]['qs'], 'action=delete')
      ) {
        unset($links[$link_key]);
      }
    }
  }
}

/**
 * Hook implementation: hook_civicrm_unsubscribeGroups().
 *
 * @param string $op
 * @param int|string|null $mailingId
 * @param int|string $contactId
 * @param array<int|string> $groups
 * @param array<int|string> $baseGroups
 *
 * @return void
 *
 * @link https://docs.civicrm.org/dev/en/latest/hooks/hook_civicrm_unsubscribeGroups/
 */
function uimods_civicrm_unsubscribeGroups($op, $mailingId, $contactId, &$groups, &$baseGroups): void {
  if ($op === 'unsubscribe') {
    CRM_Uimods_MailingUnsubscribe::handleUnsubscribeGroups($mailingId, $contactId, $groups, $baseGroups);
  }
}

/**
 * Hook implementation: hook_civicrm_searchTasks().
 *
 * @param string $objectType
 * @param array<int|string, array<string, mixed>> $tasks
 *
 * @return void
 *
 * @link https://docs.civicrm.org/dev/en/master/hooks/hook_civicrm_searchTasks
 */
function uimods_civicrm_searchTasks($objectType, &$tasks): void {
  if (!CRM_Core_Permission::check('edit groups')) {
    foreach (array_keys($tasks) as $key) {
      if ($tasks[$key]['class'] === 'CRM_Contact_Form_Task_SaveSearch') {
        unset($tasks[$key]);
      }
    }
  }
}

/**
 * Hook implementation: hook_civicrm_alterMenu().
 *
 * @param array<string, mixed> $items
 *
 * @return void
 *
 * @link https://docs.civicrm.org/dev/en/master/hooks/hook_civicrm_searchTasks
 */
function uimods_civicrm_alterMenu(&$items) {
  CRM_Uimods_AdjustPagePermissions::handleAlterMenu($items);
}
