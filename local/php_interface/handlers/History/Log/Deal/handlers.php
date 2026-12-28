<?php if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

use Bitrix\Crm\Service\Container;
use Bitrix\Main\Diag\Debug;
use Bitrix\Crm\DealTable;

$eventManager = \Bitrix\Main\EventManager::getInstance();
$eventManager->addEventHandler("crm", "OnBeforeCrmDealUpdate", ["CHfsHistoryLogEvents", "OnBeforeCrmDealUpdateHandler"], 100);
$eventManager->addEventHandler("crm", "OnAfterCrmDealUpdate", ["CHfsHistoryLogEvents", "OnAfterCrmDealUpdateHandler"], 110);
$eventManager->addEventHandler("crm", "OnAfterCrmDealAdd", ["CHfsHistoryLogEvents", "OnAfterCrmDealAddHandler"], 110);

class CHfsHistoryLogEvents
{
    private static string $stageCallBaseId = ''; //Стадия База обзвона
    private static string $stageCallWarningId = ''; //Стадия срочно
    private static string $stageNewLidTailId = ''; //Стадия срочно
    private static string $createdById = ''; //Поле в b2b привлечение Зарегистрировал
    // сюда запомним старую стадию
    protected static array $oldStages = [];

    public static function OnBeforeCrmDealUpdateHandler(&$arFields): bool
    {
        /**
         *  ДОБАВЛЕНО: изменение поля Зарегистрировал при смене стадии
         */

        global $USER;
        if (!empty($arFields['ID'])) {
            $deal = DealTable::getById((int)$arFields['ID'])->fetch();
            if (!empty($deal['STAGE_ID'])) {
                self::$oldStages[$arFields['ID']] = $deal['STAGE_ID'];
            }
        }

        $dealId = (int)$arFields['ID'];
        $newStage = $arFields['STAGE_ID'];
        $oldStage = self::$oldStages[$dealId] ?? null;
        $stageCallBaseId = self::getStageCallBaseId();
        $stageCallWarningId = self::getStageCallWarningId();
        $stageNewLidTailId = self::getStageNewLidTailId();
        $createdById = self::createdBy();
        $userBotId = \Hfs\History\Log::getUserBotId();

        // только если старая стадия = "База обзвона" или старая = "Срочно", а новая любая другая
        if (
            ($oldStage === $stageCallBaseId || $oldStage === $stageCallWarningId)
            && $newStage !== $stageCallBaseId
            && $newStage !== $stageCallWarningId
        ){
            $userId = 0;

            if (is_object($USER) && method_exists($USER, 'GetID')) {
                $userId = (int)$USER->GetID();
            }

            if ($userId <= 0 && !empty($arFields['MODIFY_BY_ID'])) {
                $userId = (int)$arFields['MODIFY_BY_ID'];
            }

            if ($userId <= 0) {
                $userId = (int)$userBotId;
            }

            $arFields[$createdById] = $userId;
        }

        // для Лид-новый партнер хвостик, если старая стадия = "Лид-новый партнер хвостик", а новая любая другая
        if (
            ($oldStage === $stageNewLidTailId)
            && $newStage !== $stageNewLidTailId
        ){
            $userId = 0;

            if (is_object($USER) && method_exists($USER, 'GetID')) {
                $userId = (int)$USER->GetID();
            }

            if ($userId <= 0 && !empty($arFields['MODIFY_BY_ID'])) {
                $userId = (int)$arFields['MODIFY_BY_ID'];
            }

            if ($userId <= 0) {
                $userId = (int)$userBotId;
            }

            $arFields[$createdById] = $userId;
        }

        return true;
    }

    public static function OnAfterCrmDealAddHandler($arFields): bool
    {
        $userBotId = \Hfs\History\Log::getUserBotId();

        # Стадия сделки
        if (is_set($arFields['STAGE_ID']) && !empty($arFields['STAGE_ID'])) {
            $fieldName = 'STAGE_ID';
            $resAdd = Hfs\History\Log::addHistoryLog($fieldName, $arFields);
        }
        # Ответственный
        if (is_set($arFields['ASSIGNED_BY_ID']) && !empty($arFields['ASSIGNED_BY_ID'])) {
            $fieldName = 'ASSIGNED_BY_ID';
            $resAdd = Hfs\History\Log::addHistoryLog($fieldName, $arFields);
        }
        return true;
    }

    public static function OnAfterCrmDealUpdateHandler($arFields): bool
    {
        global $USER;
        $userBotId = \Hfs\History\Log::getUserBotId();

        # Изменение стадии сделки
        if (is_set($arFields['STAGE_ID']) && !empty($arFields['STAGE_ID'])) {

            $fieldName = 'STAGE_ID';
            $lastRow = Hfs\History\Log::getLastRow([
                'UF_ENTITY_TYPE' => 'DEAL',
                'UF_ENTITY_ID' => $arFields['ID'],
                'UF_ENTITY_FIELD' => "$fieldName",
            ]);

            if (empty($lastRow) || $lastRow['UF_VALUE_FROM'] != $arFields[$fieldName]) {
                $resAdd = Hfs\History\Log::addHistoryLog($fieldName, $arFields);

                if (!empty($lastRow['ID'])) {
                    $userId = 0;

                    if (is_object($USER) && method_exists($USER, 'GetID')) {
                        $userId = (int)$USER->GetID();
                    }

                    if ($userId <= 0 && !empty($arFields['MODIFY_BY_ID'])) {
                        $userId = (int)$arFields['MODIFY_BY_ID'];
                    }

                    if ($userId <= 0) {
                        $userId = $userBotId;
                    }
                    $id = $lastRow['ID'];
                    $arLogFields = [
                        'UF_VALUE_TO' => $arFields[$fieldName],
                        'UF_DATE_TO' => Hfs\History\Log::getCurrentDateTime(),
                        'UF_MODIFY_BY_ID' => !empty($arFields['MODIFY_BY_ID']) ? $arFields['MODIFY_BY_ID'] : $userBotId, // Bot Bitrix24
                        'UF_CHANGED_BY_ID' => $userId,
                    ];
                    $resUpdate = Hfs\History\Log::update($id, $arLogFields);
                }
            }
        }

        # Изменение ответственного
        if (is_set($arFields['ASSIGNED_BY_ID']) && !empty($arFields['ASSIGNED_BY_ID'])) {
            $fieldName = 'ASSIGNED_BY_ID';
            $lastRow = Hfs\History\Log::getLastRow([
                'UF_ENTITY_TYPE' => 'DEAL',
                'UF_ENTITY_ID' => $arFields['ID'],
                'UF_ENTITY_FIELD' => "$fieldName",
            ]);

            if (empty($lastRow) || $lastRow['UF_VALUE_FROM'] != $arFields[$fieldName]) {
                $resAdd = Hfs\History\Log::addHistoryLog($fieldName, $arFields);

                if (!empty($lastRow['ID'])) {
                    $userId = 0;

                    if (is_object($USER) && method_exists($USER, 'GetID')) {
                        $userId = (int)$USER->GetID();
                    }

                    if ($userId <= 0 && !empty($arFields['MODIFY_BY_ID'])) {
                        $userId = (int)$arFields['MODIFY_BY_ID'];
                    }

                    if ($userId <= 0) {
                        $userId = $userBotId;
                    }
                    $id = $lastRow['ID'];
                    $arLogFields = [
                        'UF_VALUE_TO' => $arFields[$fieldName],
                        'UF_DATE_TO' => Hfs\History\Log::getCurrentDateTime(),
                        'UF_MODIFY_BY_ID' => !empty($arFields['MODIFY_BY_ID']) ? $arFields['MODIFY_BY_ID'] : $userBotId, // Bot Bitrix24
                        'UF_CHANGED_BY_ID' => $userId,
                    ];
                    $resUpdate = Hfs\History\Log::update($id, $arLogFields);
                }
            }
        }

        return true;
    }
    public static function getStageCallBaseId(): string
    {
        if(!empty(self::$stageCallBaseId))
            return self::$stageCallBaseId;

        $uCallBaseId = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uCallBaseId = \Hfs\Main\Config::getOption('STAGE_CALL_BASE_ID');

            self::$stageCallBaseId = $uCallBaseId;
        }
        return $uCallBaseId;
    }
    public static function getStageCallWarningId(): string
    {
        if(!empty(self::$stageCallWarningId))
            return self::$stageCallWarningId;

        $uCallWarningId = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uCallWarningId = \Hfs\Main\Config::getOption('STAGE_CALL_WARNING_ID');

            self::$stageCallWarningId = $uCallWarningId;
        }
        return $uCallWarningId;
    }
    public static function getStageNewLidTailId(): string
    {
        if(!empty(self::$stageNewLidTailId))
            return self::$stageNewLidTailId;

        $uNewLidTailId = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uNewLidTailId = \Hfs\Main\Config::getOption('STAGE_NEW_LID_TAIL_ID');

            self::$stageNewLidTailId = $uNewLidTailId;
        }
        return $uNewLidTailId;
    }
    public static function createdBy(): string
    {
        if(!empty(self::$createdById))
            return self::$createdById;

        $uCreatedById = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uCreatedById = \Hfs\Main\Config::getOption('UF_CRM_CREATED_BY');

            self::$createdById = $uCreatedById;
        }
        return $uCreatedById;
    }
}
