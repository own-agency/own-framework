<?php

/**
 * Agenda-import en -koppeling: een school-agenda (.ics) als momenten in de
 * `agenda` CPT. Een zelfstandige module, zelfde reden als live-search/ en
 * notifications/: geen block en geen gedeelde markup.
 *
 * Staat per site aan of uit op de ontwikkelaarspagina (twee schakelaars:
 * import en koppeling). Uit = geen beheerpagina, geen cron, geen velden in de
 * editor: de bestanden laden wel, maar elke hook controleert de schakelaar
 * zelf, zodat aan- of uitzetten zonder herladen van het theme werkt.
 *
 *   includes/parser.php         .ics → events
 *   includes/mapper.php         event → velden van een agenda-moment
 *   includes/repository.php     aanmaken/bijwerken op UID
 *   includes/admin-page.php     Agenda → Importeren
 *   includes/sync.php           de koppeling: elk uur ophalen, cron, log
 *   includes/editor-fields.php  "Niet meer bijwerken" op gekoppelde momenten
 *   includes/cli.php            wp own-agenda …
 */

defined('ABSPATH') || exit();

define('OWNFRAMEWORK_AGENDA_SYNC_DIR', __DIR__);

require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/settings.php';
require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/parser.php';
require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/mapper.php';
require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/repository.php';
require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/editor-fields.php';
require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/admin-page.php';
require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/sync.php';
require_once OWNFRAMEWORK_AGENDA_SYNC_DIR . '/includes/cli.php';
