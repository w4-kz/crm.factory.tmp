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
use \Bitrix\Crm\Service;
use Bitrix\Main\Config\Option;

class TicketSLA
{
    const TICKET_ENTITY_TYPE_ID = 1050;
    const SLA_TIME_DEFAULT = 10 * 60; // Дефолтный SLA
    const DEMO_MODE = false; // Режим презентации, показывается только у админов
    const SLA_BY_CATEGORIES = [
        13 => 'UF_STATUS_TICKET_CC',
        14 => 'UF_STATUS_TICKET_B2B',
        15 => 'UF_STATUS_TICKET_LOGISTIC',
        18 => 'UF_STATUS_TICKET_MARKETING',
    ];

    private static null|bool $isDev = null;
    private static int $slaTime = 0; // SLA Time
    private static int $hlIdSLA = 0;
    private static array $slaTimeByStages = [];
    private static null|object $factoryItem = null;
    private static array $yearHolidays  = [];
    private static array $weekHolidays  = [];

    public function __construct()
    {
        Loader::includeModule('crm');
        Loader::includeModule('iblock');
        Loader::includeModule('hfs.main');
    }

    /**
     * @return void
     */
    public static function Init(): void
    {
        global $USER;
        if (!$USER->IsAuthorized())
            return; // Иначе ошибка в форме авторизации

    }

    public static function isDev(): bool
    {
        if(self::$isDev !== null)
            return self::$isDev;

        self::$isDev = \Hfs\Utils\Helper\User::isDev();
        return self::$isDev;
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    private static function getSlaTime($itemId, $stageId = false): int|false
    {
        if(!$stageId){
            $item = self::getFactoryItem($itemId);
            $stageId = $item->getStageId();
            $categoryId = $item->getCategoryId();
        }
        else{
            # Получаем $categoryId из $stageId
            $ar = explode(':', $stageId);
            $categoryId = (int)str_replace('DT' . self::TICKET_ENTITY_TYPE_ID . '_', '', $ar[0]);
        }

        if(empty($categoryId) && $categoryId !== 0)
            return self::SLA_TIME_DEFAULT;


        $slaTimeByStages = self::getSlaTimeByCategory($categoryId);
        return $slaTimeByStages[$stageId] ?? self::SLA_TIME_DEFAULT;
    }

    /**
     * @throws ObjectPropertyException
     * @throws LoaderException
     * @throws ArgumentException
     * @throws SystemException
     */
    public static function getSlaTimeByCategory($categoryId): array
    {
        if(!empty(self::$slaTimeByStages))
            return self::$slaTimeByStages;
        if(empty(self::SLA_BY_CATEGORIES[$categoryId]))
            return [];
        #DATA
        $hlbId = self::getHlIdSLA();
        $hlBlock = HighloadBlockTable::getById($hlbId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $filter = [];

        $arStages = [];
        foreach (self::SLA_BY_CATEGORIES as $val){
            $arStages[] = $val;
        }
        $select = array_merge($arStages, ['UF_SLA_TIME']);
        $slaTimes = $entity_data_class::getList([
            'select' => $select,
            'filter' => $filter,
            'order' => ['ID' => 'ASC'],
        ])->fetchAll();
        $slaTimes = array_column($slaTimes, 'UF_SLA_TIME', self::SLA_BY_CATEGORIES[$categoryId]);
        foreach ($slaTimes as $key => $value) {
            if ($key === '') {
                unset($slaTimes[$key]);
            }
        }
        if(empty($slaTimes))
            $slaTimes = [];

        self::$slaTimeByStages = $slaTimes;
        return self::$slaTimeByStages;
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    public static function getSlaDeadline($itemId, $stageId = false, $returnType = 'js'): string|object
    {
        global $DB;
        $slaTime =  self::getSlaTime($itemId, $stageId);
        $arControlFields = [
            'UF_ENTITY_TYPE' => 'TICKET',
            'UF_ENTITY_ID' => $itemId,
            'UF_ENTITY_FIELD' => "STAGE_ID",
        ];
        $historyLogLastRow = \Hfs\History\Log::getLastRow($arControlFields);
        $objDateTime = $historyLogLastRow['UF_DATE_FROM'];
        if(!empty($objDateTime) && is_object($objDateTime)) {
            $objDateTime->add("+{$slaTime} seconds");
        }
        else{
            $objDateTime = new \Bitrix\Main\Type\DateTime();
            $objDateTime->add("+{$slaTime} seconds");
        }
        if($returnType == 'objDateTime') {
            return $objDateTime;
        }
        elseif($returnType == 'siteFormat') {
            return $DB->FormatDate($objDateTime->format("Y-m-d H:i:s"), "YYYY-MM-DD HH:MI:SS", \CSite::GetDateFormat());
        }
        else{
            return $objDateTime->format("Y-m-d") . 'T' . $objDateTime->format("H:i:s");
        }

    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    public static function getHlIdByCode($code): int
    {
        return \Hfs\Utils\Helper\General::getHlId($code);
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    private static function getHlIdSLA(): int
    {
        if(self::$hlIdSLA != 0)
            return self::$hlIdSLA;
        self::$hlIdSLA = (int)self::getHlIdByCode('HlbTicketSLA');
        return self::$hlIdSLA;
    }

    public static function getDeadline($objMovedTime, $slaTime): object
    {
        #todo: добавить учет рабочего времени и выходных
        # 1. раб время 9:00-20:00
        # 2. Выходные Сб, Вс + Праздники
        return \Bitrix\Main\Type\DateTime::createFromTimestamp($objMovedTime->getTimestamp())->add("+{$slaTime} seconds");
    }

    public static function getDeadlineRealTime($objMovedTime, $slaTime, $workdayStartHour, $workdayStartMinute, $workdayEndHour, $workdayEndMinute): object
    {
        /**
         * Расчёт срока исполнения по рабочему времени:
         *  - учитываются только часы 09:00–20:00
         *  - суббота и воскресенье считаются нерабочими
         *  - праздники можно добавить в isHoliday()
         */

        // Текущая точка (момент входа в стадию)
        $currentTs = $objMovedTime->getTimestamp();

        // Нормализуем старт: если попали в нерабочее время/выходной – переносим на ближайший рабочий интервал
        $currentTs = self::normalizeToWorkTime($currentTs,$workdayStartHour,$workdayStartMinute,$workdayEndHour,$workdayEndMinute);

        $remaining = (int)$slaTime;

        while ($remaining > 0) {
            $current = \Bitrix\Main\Type\DateTime::createFromTimestamp($currentTs);

            // Если день нерабочий — сразу прыгаем к началу следующего рабочего дня
            if (!self::isWorkingDay($current)) {
                $currentTs = self::getNextWorkdayStartTs($currentTs,$workdayStartHour, $workdayStartMinute);
                continue;
            }

            // Текущие время/дата
            $year  = (int)$current->format('Y');
            $month = (int)$current->format('m');
            $day   = (int)$current->format('d');
            $hour  = (int)$current->format('H');
            $min   = (int)$current->format('i');
            $sec   = (int)$current->format('s');

            // Граница рабочего дня (сегодня, 20:00:00)
            $workEndTs = mktime(
                $workdayEndHour,
                $workdayEndMinute,
                0,
                $month,
                $day,
                $year
            );

            // Если мы сейчас до начала рабочего дня — сдвигаем к 09:00
            $workStartTs = mktime(
                $workdayStartHour,
                $workdayStartMinute,
                0,
                $month,
                $day,
                $year
            );
            if ($currentTs < $workStartTs) {
                $currentTs = $workStartTs;
            }

            // Если уже после конца рабочего дня — прыгаем на следующий рабочий день
            if ($currentTs >= $workEndTs) {
                $currentTs = self::getNextWorkdayStartTs($currentTs,$workdayStartHour, $workdayStartMinute);
                continue;
            }

            // Сколько секунд осталось в текущем рабочем дне
            $secondsTillEnd = $workEndTs - $currentTs;

            if ($remaining <= $secondsTillEnd) {
                // SLA укладывается в текущий рабочий день
                $currentTs += $remaining;
                $remaining = 0;
            } else {
                // Не хватает текущего дня: вычитаем его и переносимся на следующий рабочий
                $remaining -= $secondsTillEnd;
                $currentTs = self::getNextWorkdayStartTs($workEndTs,$workdayStartHour, $workdayStartMinute);
            }
        }

        return \Bitrix\Main\Type\DateTime::createFromTimestamp($currentTs);
    }

    /**
     * Нормализует timestamp к ближайшему рабочему времени:
     *  - если внутри рабочего интервала рабочего дня — возвращает как есть
     *  - если до 09:00 — сдвигает на 09:00
     *  - если после 20:00 или выходной — сдвигает на начало ближайшего рабочего дня (09:00)
     */
    protected static function normalizeToWorkTime(int $timestamp,$workdayStartHour,$workdayStartMinute,$workdayEndHour,$workdayEndMinute): int
    {
        $dt = \Bitrix\Main\Type\DateTime::createFromTimestamp($timestamp);

        // Если день нерабочий — сразу к началу следующего рабочего
        if (!self::isWorkingDay($dt)) {
            return self::getNextWorkdayStartTs($timestamp,$workdayStartHour, $workdayStartMinute);
        }

        $year  = (int)$dt->format('Y');
        $month = (int)$dt->format('m');
        $day   = (int)$dt->format('d');
        $hour  = (int)$dt->format('H');

        $workStartTs = mktime($workdayStartHour, $workdayStartMinute, 0, $month, $day, $year);
        $workEndTs   = mktime($workdayEndHour, $workdayEndMinute, 0, $month, $day, $year);

        if ($timestamp < $workStartTs) {
            // До начала рабочего дня
            return $workStartTs;
        }

        if ($timestamp >= $workEndTs) {
            // После конца рабочего дня
            return self::getNextWorkdayStartTs($timestamp,$workdayStartHour, $workdayStartMinute);
        }

        // Уже в рабочем интервале
        return $timestamp;
    }

    /**
     * Проверка, является ли дата рабочим днём.
     * Сейчас: понедельник–пятница.
     * Праздники можно добавить в отдельную таблицу/модуль и проверять здесь.
     */
    protected static function isWorkingDay(\Bitrix\Main\Type\DateTime $dt): bool
    {
        $weekDay = (int)$dt->format('N'); // 1 (понедельник) ... 7 (воскресенье)

        // Сб (6) и Вс (7) — нерабочие
        if ($weekDay >= 6) {
            return false;
        }

        // Если понадобится брать выходные из настроек
        //if (self::isWeekend($dt)) {
            //return false;
        //}

        // Праздники по настройкам (та самая строка из админки)
        if (self::isHoliday($dt)) {
            return false;
        }

        return true;
    }

    /**
     * Возвращает timestamp начала следующего рабочего дня (09:00).
     */
    protected static function getNextWorkdayStartTs(int $timestamp,$workdayStartHour, $workdayStartMinute): int
    {
        $dt = \Bitrix\Main\Type\DateTime::createFromTimestamp($timestamp);

        // Двигаемся по дням, пока не попадём на рабочий
        do {
            $dt->add('+1 day');
        } while (!self::isWorkingDay($dt));

        $year  = (int)$dt->format('Y');
        $month = (int)$dt->format('m');
        $day   = (int)$dt->format('d');

        return mktime($workdayStartHour, $workdayStartMinute, 0, $month, $day, $year);
    }
    public static function getFactoryItem($itemId): object
    {
        if(self::$factoryItem !== null && is_object(self::$factoryItem))
            return self::$factoryItem;
        $container = Service\Container::getInstance();
        $factory = $container->getFactory( self::TICKET_ENTITY_TYPE_ID );
        self::$factoryItem = $factory->getItem($itemId);
        return self::$factoryItem;
    }

    protected static function loadCalendarSettings(): void
    {
        // чтобы не дергать опции каждый раз
        if (!empty(self::$yearHolidays) || !empty(self::$weekHolidays)) {
            return;
        }

        // Праздники из настроек (та самая строка 1.01,2.01,...)
        $holidaysStr = (string) Option::get('calendar', 'year_holidays', '');
        $items = preg_split('~\s*,\s*~', $holidaysStr, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($items as $item) {
            if (preg_match('~^(\d{1,2})\.(\d{1,2})$~', $item, $m)) {
                $key = sprintf('%02d.%02d', (int)$m[1], (int)$m[2]); // d.m
                self::$yearHolidays[$key] = true;
            }
        }

        // Выходные дни недели из настроек (MO,TU,...,SA,SU)
        $weekendsStr = (string) Option::get('calendar', 'week_holidays', 'SA,SU');
        $items = preg_split('~\s*,\s*~', $weekendsStr, -1, PREG_SPLIT_NO_EMPTY);

        $map = [
            'MO' => 1,
            'TU' => 2,
            'WE' => 3,
            'TH' => 4,
            'FR' => 5,
            'SA' => 6,
            'SU' => 7,
        ];

        foreach ($items as $code) {
            if (isset($map[$code])) {
                self::$weekHolidays[$map[$code]] = true; // weekday N (1–7)
            }
        }
    }

    protected static function isHoliday(\Bitrix\Main\Type\DateTime $dt): bool
    {
        self::loadCalendarSettings();

        $key = $dt->format('d.m'); // 01.01, 07.05 и т.п.
        return isset(self::$yearHolidays[$key]);
    }

    protected static function isWeekend(\Bitrix\Main\Type\DateTime $dt): bool
    {
        self::loadCalendarSettings();

        $weekDay = (int)$dt->format('N'); // 1–7
        return isset(self::$weekHolidays[$weekDay]);
    }

    public static function getYearHolidaysForJs(): array
    {
        self::loadCalendarSettings();
        // Ключи вида "01.01", "07.05" и т.д.
        return array_keys(self::$yearHolidays);
    }
}