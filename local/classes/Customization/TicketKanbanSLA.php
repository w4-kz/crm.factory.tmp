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
class TicketKanbanSLA extends TicketSLA
{
    const DEMO_MODE = false; // Режим презентации, показывается только у админов

    // Рабочее время из модуля hfs_main_config
    private static string $workdayStartHour   = '';
    private static string $workdayStartMinute = '';

    private static string $workdayEndHour     = '';
    private static string $workdayEndMinute   = '';
    private static string $ufResumeName = '';
    private static int $hlIdSLAResume = 0;

    /**
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws LoaderException
     */
    public static function Init(): void
    {
        global $USER;
        if (!$USER->IsAuthorized())
            return; // Иначе ошибка в форме авторизации

        #todo: rm for Final release
        if(self::DEMO_MODE && !$USER->IsAdmin())
            return; //
        #todo END
        $self = new self();
        $checkUrl = \Hfs\Utils\Helper\General::checkSmartProcByUrl();

        if(!$checkUrl['success'])
            return; // URL не соответствует Smart-process

        if($checkUrl['entityTypeId'] != self::TICKET_ENTITY_TYPE_ID)
            return; // URL не SP: Тикеты
        
        $type = $checkUrl['type'];
        switch ($type) {
            case 'kanban':
                $viewType = 'TICKET_VIEW_KANBAN';
                break;
            default:
                return;
        }

        $arJsConfig = [
            'HfsCustomizationTicketKanbanSLA' => [
                'js' => '/local/classes/Customization/js/TicketKanbanSLA.js',
                'css' => '/local/classes/Customization/css/TicketKanbanSLA.css',
                'lang' => '/local/classes/Customization/lang/' . LANGUAGE_ID . '/TicketKanbanSLA.php',
                'rel' => [ 'jquery', 'ajax' ]

            ]
        ];
        foreach ($arJsConfig as $ext => $arExt) {
            \CJSCore::RegisterExt($ext, $arExt);
        }
        \CJSCore::Init(["HfsCustomizationTicketKanbanSLA"]);

        $sessionId = bitrix_sessid();
        $id = (int)$checkUrl['itemId'];
        $categoryId = (int)$checkUrl['categoryId'];
        try {
            $arSlaTimes = self::getSlaTimeByCategory($categoryId);
        } catch (\Bitrix\Main\ObjectPropertyException|ArgumentException|LoaderException|SystemException $e) {
            $arSlaTimes = [];
        }
        $arFirstLoadTickets = self::getFirstLoadTickets($categoryId);

        $arFirstLoadTicketsJS = self::prepareDataForeJS($arFirstLoadTickets);

        $workdayStartHour = self::workdayStartHour();
        $workdayStartMinute = self::workdayStartMinute();
        $workdayEndHour = self::workdayEndHour();
        $workdayEndMinute = self::workdayEndMinute();
        $editorCfg = array(
            'id' => $id,
            'categoryId' => $categoryId,
            'sessId' => $sessionId,
            'serviceUrl' => '/local/classes/Customization/ajax/TicketSLA.php?' . bitrix_sessid_get(),
            'siteId' => SITE_ID,
            'ownerType' => 'TICKET',
            'viewMode' => 'TICKET_VIEW',
            'viewType' => $viewType,
            'isDev' => self::isDev(),
            'slaTimes' => $arSlaTimes,
            'firstLoadTickets' => $arFirstLoadTicketsJS,
            #todo: For debugging
            'getFirstLoadTickets($categoryId)' => $arFirstLoadTickets,
            'workdayStartHour'   => $workdayStartHour,
            'workdayStartMinute' => $workdayStartMinute,
            'workdayEndHour'     => $workdayEndHour,
            'workdayEndMinute'   => $workdayEndMinute,
            'yearHolidays' => self::getYearHolidaysForJs(),
        );
        $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

        $js = "<script type='text/javascript'>" . "BX.HfsCustomizationTicketKanbanSLAOn = {}; BX.ready(function(){BX.HfsCustomizationTicketKanbanSLAOn = BX.HfsCustomizationTicketKanbanSLA.create($id, $config)});" . "</script>";
        Asset::getInstance()->addString($js);
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    private static function getFirstLoadTickets($categoryId, $byStages = false): array
    {
        #DATA
        $container = Service\Container::getInstance();
        $factory = $container->getFactory( self::TICKET_ENTITY_TYPE_ID );

        // Получаем dataClass для ORM-запросов
        $dataClass = $factory->getDataClass();

        $arSlaTimeByCategory = self::getSlaTimeByCategory($categoryId);
        $arSelect = [
            'ID',
            'TITLE',
            'CREATED_TIME',
            'CATEGORY_ID',
            'STAGE_ID',
            //'PREVIOUS_STAGE_ID',
            'MOVED_TIME',

        ];

        $arResult = [];
        foreach ($arSlaTimeByCategory as $stageId => $slaTimeDefault) {
            $arFilter = [
                'CATEGORY_ID' => $categoryId,
                'STAGE_ID' => $stageId,
            ];

            # SP_TICKET_FIELD_RESUME_ID [UF_CRM_6_1740582961] (see: table_name=hfs_main_config)
            if(self::getUfResumeName())
                $arSelect[] = self::getUfResumeName();

            // Получаем данные напрямую через ORM
            try {
                $rsElements = $dataClass::getList([
                    'select' => $arSelect,
                    'filter' => $arFilter,
                    'order' => ['ID' => 'DESC'],
                    #todo: If more data then use limit = 100
                    'limit' => '200'
                ]);

                $arRes = [];
                while ($elementData = $rsElements->fetch()) {
                    $elementData['SLA_TIME_DEFAULT'] = $slaTimeDefault;
                    $arRes[] = $elementData;
                }
            }
            catch (\Bitrix\Main\ObjectPropertyException|ArgumentException|LoaderException|SystemException $e) {
                $arRes = ['ERROR' => $e->getMessage()];
            }
            if($byStages)
                $arResult[$stageId] = $arRes;
            else
                $arResult = array_merge($arResult, $arRes);
        }
        return $arResult;
    }

    public static function prepareDataForeJS(array $data, $dataType = 'firstLoadTickets'): array
    {

        $arResult = [];
        switch ($dataType) {
            case 'firstLoadTickets':
                $ufResumeName = self::getUfResumeName();
                foreach ($data as $val) {
                    if(is_array($val))
                    {
                        $stageId = $val['STAGE_ID'];
                        $itemId = $val['ID'];
                        $arResult[$stageId][$itemId] = $val;

                        # Преобразовываем objects DateTime в формат для JS
                        $createdTime = $val['CREATED_TIME']->format('Y-m-d') . 'T' . $val['CREATED_TIME']->format('H:i:s');
                        $arResult[$stageId][$itemId]['CREATED_TIME'] = $createdTime;
                        $movedTime = $val['MOVED_TIME']->format('Y-m-d') . 'T' . $val['MOVED_TIME']->format('H:i:s');
                        $arResult[$stageId][$itemId]['MOVED_TIME'] = $movedTime;

                        # Дата смены стадии из тикета, Если нету, то текущее время
                        $objMovedTime = is_object($val['MOVED_TIME'])? $val['MOVED_TIME'] : new \Bitrix\Main\Type\DateTime();
                        # SLA в зависимости от стадии (из HL-HlbTicketSLA). Принимаем его значение по умолчанию.
                        $slaTimeDefault = (int)(!empty($val['SLA_TIME_DEFAULT'])?$val['SLA_TIME_DEFAULT']:self::SLA_TIME_DEFAULT);
                        # SLA в зависимости от Резюме
                        $slaTime = self::getSlaTimeByResume((int)$val[$ufResumeName], $stageId, $slaTimeDefault);
                        $arResult[$stageId][$itemId]['SLA_TIME'] = $slaTime;

                        $objSlaDeadline = self::getDeadline($objMovedTime, $slaTime);
                        $objSlaDeadlineRealTime = self::getDeadlineRealTime($objMovedTime, $slaTime, self::workdayStartHour(), self::workdayStartMinute(), self::workdayEndHour(), self::workdayEndMinute());
                        $slaDeadline = $objSlaDeadline->format('Y-m-d') . 'T' . $objSlaDeadline->format('H:i:s');
                        $slaDeadlineRealTime = $objSlaDeadlineRealTime->format('Y-m-d') . 'T' . $objSlaDeadlineRealTime->format('H:i:s');
                        $arResult[$stageId][$itemId]['SLA_DEADLINE'] = $slaDeadline;
                        $arResult[$stageId][$itemId]['SLA_DEADLINE_REAL_TIME'] = $slaDeadlineRealTime;
                        # Resume
                        $arResult[$stageId][$itemId]['RESUME_ID'] = $val[$ufResumeName];
                    }
                }
                break;

            case 'KanbanGridOnItemMoved':
                $ufResumeName = self::getUfResumeName();
                $val = $data;
                $stageId = $val['STAGE_ID'];
                $itemId = $val['ID'];
                $arResult[$itemId] = $val;

                # Преобразовываем objects DateTime в формат для JS
                $createdTime = $val['CREATED_TIME']->format('Y-m-d') . 'T' . $val['CREATED_TIME']->format('H:i:s');
                $arResult[$itemId]['CREATED_TIME'] = $createdTime;
                $movedTime = $val['MOVED_TIME']->format('Y-m-d') . 'T' . $val['MOVED_TIME']->format('H:i:s');
                $arResult[$itemId]['MOVED_TIME'] = $movedTime;

                # Дата смены стадии из тикета, Если нету, то текущее время
                $objMovedTime = is_object($val['MOVED_TIME'])? $val['MOVED_TIME'] : new \Bitrix\Main\Type\DateTime();
                # SLA в зависимости от стадии (из HL-HlbTicketSLA). Принимаем его значение по умолчанию.
                $slaTimeDefault = (int)(!empty($val['SLA_TIME_DEFAULT'])?$val['SLA_TIME_DEFAULT']:self::SLA_TIME_DEFAULT);
                # SLA в зависимости от Резюме
                $slaTime = self::getSlaTimeByResume((int)$val[$ufResumeName], $stageId, $slaTimeDefault);
                $arResult[$itemId]['SLA_TIME'] = $slaTime;

                $objSlaDeadline = self::getDeadline($objMovedTime, $slaTime);
                $objSlaDeadlineRealTime = self::getDeadlineRealTime($objMovedTime, $slaTime, self::workdayStartHour(), self::workdayStartMinute(), self::workdayEndHour(), self::workdayEndMinute());

                $slaDeadline = $objSlaDeadline->format('Y-m-d') . 'T' . $objSlaDeadline->format('H:i:s');
                $slaDeadlineRealTime = $objSlaDeadlineRealTime->format('Y-m-d') . 'T' . $objSlaDeadlineRealTime->format('H:i:s');

                $arResult[$itemId]['SLA_DEADLINE'] = $slaDeadline;
                $arResult[$itemId]['SLA_DEADLINE_REAL_TIME'] = $slaDeadlineRealTime;
                # Resume
                $arResult[$itemId]['RESUME_ID'] = $val[$ufResumeName];
                break;
            default:
                $arResult = $data;
                break;
        }
        return $arResult;
    }
    public static function getUfResumeName(): false|string
    {
        if(!empty(self::$ufResumeName))
            return self::$ufResumeName;
        if(Loader::includeModule('hfs.main')) {
            self::$ufResumeName = \Hfs\Main\Config::getOption('SP_TICKET_FIELD_RESUME_ID');
            return self::$ufResumeName;
        }
        return false;
    }

    /**
     * @param int $resumeId ID Значения UF-поля "Резюме" (в Тикетах) - UF_CRM_6_1740582961
     * @param int $slaTimeDefault
     * @return int
     */
    public static function getSlaTimeByResume( int $resumeId, $stageId, int $slaTimeDefault): int
    {
        //Зависимость SLA Time от Резюме. Если в списке резюме нет, то берем дефолтное значение
        if (!$resumeId || !$stageId) {
            return (int)$slaTimeDefault;
        }

        $listResumeId = self::getResumeId($resumeId);

        $slaTime = $slaTimeDefault;

        if ($listResumeId != 0){
            $hlbId = self::getHlbTicketSLAResume();
            $hlBlock = HighloadBlockTable::getById($hlbId)->fetch();
            $entity = HighloadBlockTable::compileEntity($hlBlock);
            $entity_data_class = $entity->getDataClass();

            $filter = [
                'UF_STAGE_ID' => $stageId,
                'UF_RESUME_ID' => $listResumeId,
            ];

            $res = $entity_data_class::getList([
                'select' => [
                    'ID',
                    'UF_SLA_TIME',
                ],
                'filter' => $filter,
            ]);

            while ($row = $res->fetch()) {
                $slaTime = $row['UF_SLA_TIME'];
            }
            if(empty($slaTime))
                $slaTime = $slaTimeDefault;
        }

        return (int)$slaTime;
    }

    private static function getResumeId( int $resumeId): int
    {
        Loader::includeModule('iblock');

        $listResumeId = 0;

        $filter = [
            'IBLOCK_CODE' => 'resume',
            'ACTIVE'      => 'Y',
            'PROPERTY_TICKET_UF_RESUME_ID' => $resumeId,
        ];

        $select = [
            'ID',
        ];

        $res = \CIBlockElement::GetList([], $filter, false, ['nTopCount' => 1], $select);

        if ($item = $res->GetNext()) {
            $listResumeId = $item['ID'];
        }

        return $listResumeId;
    }

    private static function getHlbTicketSLAResume(): int
    {
        if(self::$hlIdSLAResume != 0)
            return self::$hlIdSLAResume;
        self::$hlIdSLAResume = (int)self::getHlIdByCode('HlbTicketSLAResume');
        return self::$hlIdSLAResume;
    }

    // Возвращает время из hfs_main_config
    // Начало рабочего времени часы
    public static function workdayStartHour(): int|false
    {
        if(!empty(self::$workdayStartHour))
            return self::$workdayStartHour;
        if(Loader::includeModule('hfs.main')) {
            self::$workdayStartHour = \Hfs\Main\Config::getOption('WORKDAY_START_HOUR');
            return self::$workdayStartHour;
        }
        return false;
    }
    // Начало рабочего времени минуты
    public static function workdayStartMinute(): int|false
    {
        if(!empty(self::$workdayStartMinute))
            return self::$workdayStartMinute;
        if(Loader::includeModule('hfs.main')) {
            self::$workdayStartMinute = \Hfs\Main\Config::getOption('WORKDAY_START_MINUTE');
            return self::$workdayStartMinute;
        }
        return false;
    }
    // Конец рабочего времени часы
    public static function workdayEndHour(): int|false
    {
        if(!empty(self::$workdayEndHour))
            return self::$workdayEndHour;
        if(Loader::includeModule('hfs.main')) {
            self::$workdayEndHour = \Hfs\Main\Config::getOption('WORKDAY_END_HOUR');
            return self::$workdayEndHour;
        }
        return false;
    }
    // Конец рабочего времени минуты
    public static function workdayEndMinute(): int|false
    {
        if(!empty(self::$workdayEndMinute))
            return self::$workdayEndMinute;
        if(Loader::includeModule('hfs.main')) {
            self::$workdayEndMinute = \Hfs\Main\Config::getOption('WORKDAY_END_MINUTE');
            return self::$workdayEndMinute;
        }
        return false;
    }
}