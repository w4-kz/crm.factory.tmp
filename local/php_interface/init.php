<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true)
    die();

#События
require_once __DIR__ . "/handlers/History/Log/Deal/handlers.php";
require_once __DIR__ . "/handlers/History/Log/Ticket/handlers.php";
require_once __DIR__ . "/handlers/Customization/General/handlers.php";
require_once __DIR__ . "/handlers/hr/handlers.php";
require_once __DIR__ . "/handlers/Customization/UserAccount/handlers.php";
/*
 * Подключим кастомные классы и функции
 */
$dir = '/local/classes/';
CModule::AddAutoloadClasses(
    '',
    array(
        # Helpers
        '\Hfs\Utils\Helper\General' => $dir . '/Utils/Helper/General.php', // вспомогательные методы (общие)
        '\Hfs\Utils\Helper\User' => $dir . '/Utils/Helper/User.php', // вспомогательные методы (по пользователям)
        # Журнал
        '\\Hfs\\Ticket\\Log' => $dir . 'Ticket/Log.php', // журнал изменений тикета (OLD)
        '\\Hfs\\History\\Log' => $dir . 'History/Log.php', // Журнал событий для отчетов
        # Кастомизация портала
        '\\Hfs\\Customization\\General' => $dir . 'Customization/General.php', //  (общая)
        '\\Hfs\\Customization\\Tickets' => $dir . 'Customization/Tickets.php', // Тикеты
        '\\Hfs\\Customization\\TicketSLA' => $dir . 'Customization/TicketSLA.php', // SLA для Тикетов (Details)
        '\\Hfs\\Customization\\TicketKanbanSLA' => $dir . 'Customization/TicketKanbanSLA.php', // SLA для Тикетов (Kanban)
        '\\Hfs\\Customization\\TicketKanbanSLAOn' => $dir . 'Customization/TicketKanbanSLAOn.php', // SLA для Тикетов (Kanban)
        //'\\Hfs\\Customization\\TicketComment' => $dir . 'Customization/TicketComment.php', // Тикеты - Комментарии и файлы в модалке (Для доступа к комментарием, если нет доступа на изменение тикета)
        '\Hfs\Customization\UserAccount' => $dir . 'Customization/UserAccount.php', // Custom для Личного кабинета пользователя

        # Widget для HR
        '\Hfs\Hr\Widget' => $dir . 'Hr/Widget.php',
        # Интеграция с Head Hunter
        '\Hfs\Hr\IntegrationHh' => $dir . 'Hr/IntegrationHh.php',
        # Комментарий в Таймлайне для Наблюдателя & при отказе (другая причина)
        '\Hfs\Hr\Comment' => $dir . 'Hr/Comment.php',
        # Доступы к функционалу HR
        '\Hfs\Hr\Access' => $dir . 'Hr/Access.php',
        # Поздравление с ДР
        '\Hfs\Hr\Birthday' => $dir . 'Hr/Birthday.php',

        # HalykMarket REST
        '\Hfs\External\HalykMarket\Event\BaseEvent' => $dir . 'External/HalykMarket/Event/BaseEvent.php',
        '\Hfs\External\HalykMarket\Event\Rest' => $dir . 'External/HalykMarket/Event/Rest.php',
        '\Hfs\External\HalykMarket\Rest\BaseRest' => $dir . 'External/HalykMarket/Rest/BaseRest.php',
        '\Hfs\External\HalykMarket\Rest\Api\AddDeal' => $dir . 'External/HalykMarket/Rest/Api/AddDeal.php',
    )
);

# Регистрируем кастомный REST
if (\Bitrix\Main\Loader::includeModule('rest')) {
    \Hfs\External\HalykMarket\Event\BaseEvent::init();
}

# New Customization D7 (container+factory)
if (file_exists(__DIR__ . "/handlers/Customization/Ticket/Interface/handlers.php")) {
    require_once __DIR__ . "/handlers/Customization/Ticket/Interface/handlers.php";
}
if (file_exists(__DIR__ . "/handlers/Customization/Hr/Interface/handlers.php")) {
    require_once __DIR__ . "/handlers/Customization/Hr/Interface/handlers.php";
}


# Подключаем только агент-функцию (для cron и AddAgent)
$agentFile = $_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_6_195/agent_handler.php";
if (file_exists($agentFile)) {
    require_once($agentFile);
}