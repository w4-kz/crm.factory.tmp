<?php
const CRM_USE_TICKET_HISTORY_LOG = true;
if (defined('CRM_USE_TICKET_HISTORY_LOG') && CRM_USE_TICKET_HISTORY_LOG === true)
{
    # custom: Логирование Тикета
    $fileName = __DIR__ . '/include/TicketHistoryLog.php';
    if (file_exists($fileName))
    {
        require_once ($fileName);
    }
}
