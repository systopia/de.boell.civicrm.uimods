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

class CRM_Uimods_OtherTokens {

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
    $tokens['datum'] = [
      'datum.kurz' => 'aktuelles Datum (kurz)',
      'datum.lang' => 'aktuelles Datum (lang)',
    ];
  }

  /**
   * Handles civicrm_tokenValues hook
   *
   * @param array<int|string, array<string, mixed>> $values
   *   array of values, keyed by contact id
   * @param array<int|string>|array<string, mixed>|int|string|null $cids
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
  public static function tokenValues(&$values, $cids, $job = NULL, $tokens = [], $context = NULL): void {
    if (isset($tokens['datum']) && $tokens['datum'] !== []) {
      $now = new DateTime();
      $longDateFormatter = new IntlDateFormatter(
        'de_DE',
        IntlDateFormatter::FULL,
        IntlDateFormatter::NONE,
        NULL,
        NULL,
        "EEEE, 'der' d. MMMM y"
      );
      $datum = [
        'datum.kurz' => $now->format('d.m.Y'),
        'datum.lang' => $longDateFormatter->format($now),
      ];
      foreach ($cids as $cid) {
        $values[$cid] = ($values[$cid] ?? []) + $datum;
      }
    }
  }

}
