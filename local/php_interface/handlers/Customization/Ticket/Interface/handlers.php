<?php

use Bitrix\Main\Page\Asset;

if ( !defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true ) die();

$eventManager = \Bitrix\Main\EventManager::getInstance();
$eventManager->addEventHandler("main", "OnEpilog", [ "\\Hfs\\Customization\\Tickets", "Init" ], 100);
//$eventManager->addEventHandler("main", "OnEpilog", [ "\\Hfs\\Customization\\TicketSLA", "Init" ], 100);
$eventManager->addEventHandler("main", "OnEpilog", [ "\\Hfs\\Customization\\TicketKanbanSLA", "Init" ], 100);
$eventManager->addEventHandler("main", "OnEpilog", [ "\\Hfs\\Customization\\TicketKanbanSLAOn", "Init" ], 100);
//$eventManager->addEventHandler("main", "OnEpilog", [ "\\Hfs\\Customization\\TicketComment", "Init" ], 100);  // Тикеты - Комментарии и файлы в модалке (Для доступа к комментарием, если нет доступа на изменение тикета)

/**
 * @const SP_TICKET_USE_CUSTOM_SERVICES
 * @description On/Off Custom Services
 */
#todo: Отключил TicketChangeResumeBlock,
# ACHTUNG!!! [BS-732]Тикеты: Запрет на смену резюме на всех статусах кроме "Новый"
# Логика перенесена: local/php_interface/handlers/History/Log/Ticket/include/TicketHistoryLog.php
# Иначе, не работает функционал записи в "Журнал событий для отчетов"
# see: local/php_interface/handlers/History/Log/Ticket/include/TicketHistoryLog.php
const SP_TICKET_USE_CUSTOM_SERVICES = false;
if (defined('SP_TICKET_USE_CUSTOM_SERVICES') && SP_TICKET_USE_CUSTOM_SERVICES === true)
{
    # custom:
    # Запрет на смену резюме на всех статусах кроме "Новый"
    #
    $fileName = __DIR__ . '/include/TicketChangeResumeBlock.php';
    if (file_exists($fileName))
    {
        require_once ($fileName);
    }
}