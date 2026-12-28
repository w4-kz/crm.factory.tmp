<?php

namespace Hfs\Customization;

use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\SystemException;
use Bitrix\Crm\Service;

class TicketKanbanSLAOn extends TicketSLA
{
    const TICKET_ENTITY_TYPE_ID = 1050;
    const DEMO_MODE = false; // Режим презентации, показывается только у админов

    public function __construct()
    {
        Loader::includeModule('crm');
        Loader::includeModule('iblock');
        Loader::includeModule('hfs.main');
    }

    /**
     * Инициализация SLA на детальной форме тикета (сайд-слайдер).
     *
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    public static function Init(): void
    {
        global $USER;

        if (!$USER->IsAuthorized()) {
            return; // Иначе падает форма авторизации
        }

        // Демо-режим только для админов
        if (self::DEMO_MODE && !$USER->IsAdmin()) {
            return;
        }

        $checkUrl = \Hfs\Utils\Helper\General::checkSmartProcByUrl();
        if (!$checkUrl['success']) {
            return; // URL не Smart-process
        }

        if ($checkUrl['entityTypeId'] != self::TICKET_ENTITY_TYPE_ID) {
            return; // Это не SP "Тикеты"
        }

        // Нас интересует только детальная форма
        if ($checkUrl['type'] !== 'details') {
            return;
        }

        // Работать только в сайд-слайдере
        if (!($_REQUEST['IFRAME'] == 'Y' && $_REQUEST['IFRAME_TYPE'] == 'SIDE_SLIDER')) {
            return;
        }

        $id = (int)$checkUrl['itemId'];

        // Получаем сам тикет через Factory
        $item = self::getFactoryItem($id);
        if (!$item) {
            return;
        }

        $createdTime = $item->getCreatedTime(); // \Bitrix\Main\Type\DateTime
        $movedTime   = $item->getMovedTime();   // \Bitrix\Main\Type\DateTime
        $stageId     = $item->getStageId();
        $categoryId  = $item->getCategoryId();

        // SLA по стадии (из HL HlbTicketSLA)
        $slaTimesByCategory = self::getSlaTimeByCategory($categoryId);
        $slaTimeDefault = $slaTimesByCategory[$stageId] ?? self::SLA_TIME_DEFAULT;

        // SLA c учётом резюме (если нужно)
        $ufResumeName = TicketKanbanSLA::getUfResumeName();
        $resumeId = $ufResumeName ? (int)$item->get($ufResumeName) : 0;

        // Важно: getSlaTimeByResume() public в TicketKanbanSLA, чтобы использовать одну логику
        if (method_exists(TicketKanbanSLA::class, 'getSlaTimeByResume')) {
            /** @noinspection PhpUndefinedMethodInspection */
            $slaTime = TicketKanbanSLA::getSlaTimeByResume($resumeId, $stageId, $slaTimeDefault);
        } else {
            // fallback, если private
            $slaTime = $slaTimeDefault;
        }

        // Дата входа в стадию (если нет — текущее время)
        $objMovedTime = ($movedTime instanceof \Bitrix\Main\Type\DateTime)
            ? $movedTime
            : new \Bitrix\Main\Type\DateTime();

        // "Простой" дедлайн (по календарному времени)
        $objSlaDeadline = self::getDeadline($objMovedTime, $slaTime);

        // "Реальный" дедлайн по рабочему времени (см TicketSLA::getDeadlineRealTime)
        $workdayStartHour   = TicketKanbanSLA::workdayStartHour();
        $workdayStartMinute = TicketKanbanSLA::workdayStartMinute();
        $workdayEndHour     = TicketKanbanSLA::workdayEndHour();
        $workdayEndMinute   = TicketKanbanSLA::workdayEndMinute();

        $objSlaDeadlineRealTime = self::getDeadlineRealTime(
            $objMovedTime,
            $slaTime,
            (int)$workdayStartHour,
            (int)$workdayStartMinute,
            (int)$workdayEndHour,
            (int)$workdayEndMinute
        );

        // Праздники из настроек календаря (01.01, 07.05, ...)
        $yearHolidays = self::getYearHolidaysForJs();

        $sessionId = bitrix_sessid();

        // Вставляем пустой контейнер вместо старого TimerDetail.php
        self::setTimerDetailsContainer();

        // Конфиг для JS
        $editorCfg = [
            'id'     => $id,
            'sessId' => $sessionId,
            'siteId' => SITE_ID,

            'viewType' => 'TICKET_VIEW_DETAILS',
            'isDev'    => self::isDev(),

            // Даты тикета
            'createdTime' => $createdTime instanceof \Bitrix\Main\Type\DateTime
                ? $createdTime->format('Y-m-d') . 'T' . $createdTime->format('H:i:s')
                : '',
            'movedTime' => $movedTime instanceof \Bitrix\Main\Type\DateTime
                ? $movedTime->format('Y-m-d') . 'T' . $movedTime->format('H:i:s')
                : '',

            // SLA в секундах (используется только для дебага)
            'slaTime' => (int)$slaTime,

            // Дедлайны для JS (оба варианта)
            'slaDeadline' => $objSlaDeadline->format('Y-m-d') . 'T' . $objSlaDeadline->format('H:i:s'),
            'slaDeadlineRealTime' => $objSlaDeadlineRealTime->format('Y-m-d') . 'T' . $objSlaDeadlineRealTime->format('H:i:s'),

            // Рабочее время
            'workdayStartHour'   => (int)$workdayStartHour,
            'workdayStartMinute' => (int)$workdayStartMinute,
            'workdayEndHour'     => (int)$workdayEndHour,
            'workdayEndMinute'   => (int)$workdayEndMinute,

            // Праздники
            'yearHolidays' => $yearHolidays,

            // id контейнера, куда JS сам нарисует таймеры
            'containerId' => 'hfs-ticket-sla-detail-root',
        ];

        $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

        // Регистрируем js-расширение именно для деталки
        $arJsConfig = [
            'HfsCustomizationTicketKanbanSLAOn' => [
                'js'   => '/local/classes/Customization/js/TicketKanbanSLAOn.js',
                // Можно переиспользовать css от старого TimerDetail, если там только стили таймера
                'css'  => '/local/classes/Customization/css/TicketSLA.css',
                'lang' => '/local/classes/Customization/lang/' . LANGUAGE_ID . '/TicketKanbanSLAOn.php',
                'rel'  => ['jquery', 'ajax'],
            ],
        ];
        foreach ($arJsConfig as $ext => $arExt) {
            \CJSCore::RegisterExt($ext, $arExt);
        }
        \CJSCore::Init(['HfsCustomizationTicketKanbanSLAOn']);

        // Инициализация JS-класса
        $js = "<script type='text/javascript'>"
            . "BX.ready(function(){"
            . "BX.HfsCustomizationTicketKanbanSLAOn = BX.HfsCustomizationTicketKanbanSLAOn.create($id, $config);"
            . "});"
            . "</script>";

        Asset::getInstance()->addString($js);
    }

    /**
     * Вместо include TimerDetail.php просто выводим контейнер под таймеры.
     */
    private static function setTimerDetailsContainer(): void
    {
        global $APPLICATION;

        ob_start();
        ?>
        <div id="hfs-ticket-sla-detail-root"></div>
        <?php
        $content = ob_get_clean();

        $APPLICATION->AddViewContent('below_pagetitle', $content, 100);
    }
}
