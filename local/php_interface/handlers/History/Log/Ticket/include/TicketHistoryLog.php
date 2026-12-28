<?php if ( !defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true ) die();

use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Crm\Item;
use Bitrix\Crm\Service;
use Bitrix\Crm\Service\Operation;
use Bitrix\Main\DI;
use Bitrix\Main\Loader;

const TICKET_ENTITY_TYPE_ID = 1050; // ID смарт процесса

if (Loader::includeModule('crm') && Loader::includeModule('hfs.main'))
{
    //переопределим контейнер, что бы была возможность переопределить любой метод контейнера
    $container = new class extends Service\Container {
        //переопределим фабрику, установив проверку работы нашего кода, только для необходимого смарт-процесса
        public function getFactory(int $entityTypeId): ?Service\Factory
        {
            if (defined('TICKET_ENTITY_TYPE_ID') && $entityTypeId === TICKET_ENTITY_TYPE_ID)
            {
                //получим orm-объект смарт-процесса по его $entityTypeId
                $type = $this->getTypeByEntityTypeId($entityTypeId);
                //подменим фабрику
                $factory = new class($type) extends Service\Factory\Dynamic {
                    //переопределим методы
                    public function getAddOperation(Item $item, $context = null): Operation\Add
                    {
                        //получим операции сущности
                        $operation = parent::getAddOperation($item, $context);
                        //добавим дополнительное действие, после сохранением элемента
                        return $operation->addAction(
                            Operation::ACTION_AFTER_SAVE,
                            new class extends Operation\Action {
                                public function process(Item $item): Result
                                {
                                    $arFields = [
                                        'ID' => $item->getId(),
                                        'MODIFY_BY_ID' => $item->getMovedBy(),
                                    ];

                                    # Стадия сделки
                                    $fieldName = 'STAGE_ID';
                                    $arFields['STAGE_ID'] = $item->getStageId();
                                    Hfs\History\Log::addHistoryLog($fieldName, $arFields, 'TICKET');

                                    # Ответственный
                                    $fieldName = 'ASSIGNED_BY_ID';
                                    $arFields['ASSIGNED_BY_ID'] = $item->getAssignedById();
                                    Hfs\History\Log::addHistoryLog($fieldName, $arFields, 'TICKET');
                                    return new Result();
                                }
                            }
                        );
                    }
                    public function getUpdateOperation(Item $item, $context = null): Operation\Update
                    {
                        //получим операции сущности
                        $operation = parent::getUpdateOperation($item, $context);
                        //добавим дополнительное действие, после сохранением элемента
                        $operation->addAction(
                            Operation::ACTION_AFTER_SAVE,
                            new class extends Operation\Action {
                                public function process(Item $item): Result
                                {
                                    $debugger = false;
                                    $userBotId = \Hfs\History\Log::getUserBotId();
                                    $userId = Service\Container::getInstance()->getContext()->getUserId();
                                    $stageId = $item->getStageId();

                                    $previousStageId = $item->getPreviousStageId();
                                    $modifiedById = $item->getMovedBy();
                                    $assignedById = $item->getAssignedById();

                                    # Изменение стадии тикета
                                    $lastRow = Hfs\History\Log::getLastRow([
                                        'UF_ENTITY_TYPE' => 'TICKET',
                                        'UF_ENTITY_ID' => $item->getId(),
                                        'UF_ENTITY_FIELD' => "STAGE_ID",
                                    ]);
                                    if($debugger){
                                        \Bitrix\Main\Diag\Debug::writeToFile('' . date('d.m.Y H:i:s'), '====='.__FILE__.'======', "__w4a_TicketHistoryLog.php.log");
                                        \Bitrix\Main\Diag\Debug::writeToFile(print_r($userBotId, true), '$userBotId: ' . date('d.m.Y H:i:s'), "__w4a_TicketHistoryLog.php.log");
                                        \Bitrix\Main\Diag\Debug::writeToFile(print_r($userId, true), '$userId: ' . date('d.m.Y H:i:s'), "__w4a_TicketHistoryLog.php.log");
                                        \Bitrix\Main\Diag\Debug::writeToFile(print_r($stageId, true), '$stageId: ' . date('d.m.Y H:i:s'), "__w4a_TicketHistoryLog.php.log");
                                        \Bitrix\Main\Diag\Debug::writeToFile(print_r($item->getId(), true), '$item->getId(): ' . date('d.m.Y H:i:s'), "__w4a_TicketHistoryLog.php.log");
                                        \Bitrix\Main\Diag\Debug::writeToFile(print_r($lastRow, true), '$lastRow: ' . date('d.m.Y H:i:s'), "__w4a_TicketHistoryLog.php.log");
                                    }

                                    if(empty($lastRow) || $lastRow['UF_VALUE_FROM'] != $item->getStageId()){
                                        # Стадия тикета;
                                        $fieldName = 'STAGE_ID';

                                        $arFields = [
                                            'ID' => $item->getId(),
                                            'MODIFY_BY_ID' => $item->getMovedBy(),

                                        ];
                                        $arFields['STAGE_ID'] = $item->getStageId();
                                        $resAdd = Hfs\History\Log::addHistoryLog($fieldName, $arFields, 'TICKET');

                                        if(!empty($lastRow['ID'])){
                                            $id = $lastRow['ID'];
                                            $arLogFields = [
                                                'UF_VALUE_TO' => $stageId,
                                                'UF_DATE_TO' => Hfs\History\Log::getCurrentDateTime(),
                                                'UF_MODIFY_BY_ID' => !empty($modifiedById)?$modifiedById : $userBotId, // Bot Bitrix24
                                                'UF_CHANGED_BY_ID' => $userId,
                                            ];
                                            Hfs\History\Log::update($id, $arLogFields);
                                        }
                                    }

                                    # Изменение ответственного
                                    $lastRow = Hfs\History\Log::getLastRow([
                                        'UF_ENTITY_TYPE' => 'TICKET',
                                        'UF_ENTITY_ID' => $item->getId(),
                                        'UF_ENTITY_FIELD' => "ASSIGNED_BY_ID",
                                    ]);

                                    if(empty($lastRow) || $lastRow['UF_VALUE_FROM'] != $item->getAssignedById()){
                                        # Ответственный;
                                        $fieldName = 'ASSIGNED_BY_ID';

                                        $arFields = [
                                            'ID' => $item->getId(),
                                            'MODIFY_BY_ID' => $item->getMovedBy(),

                                        ];
                                        $arFields['ASSIGNED_BY_ID'] = $item->getAssignedById();
                                        $resAdd = Hfs\History\Log::addHistoryLog($fieldName, $arFields, 'TICKET');

                                        if(!empty($lastRow['ID'])){
                                            $id = $lastRow['ID'];
                                            $arLogFields = [
                                                'UF_VALUE_TO' => $item->getAssignedById(),
                                                'UF_DATE_TO' => Hfs\History\Log::getCurrentDateTime(),
                                                'UF_MODIFY_BY_ID' => !empty($modifiedById)?$modifiedById : $userBotId, // Bot Bitrix24
                                                'UF_CHANGED_BY_ID' => $userId,
                                            ];
                                            Hfs\History\Log::update($id, $arLogFields);
                                        }
                                    }
                                    return new Result();
                                }
                            }
                        );
                        $operation->addAction(
                            Operation::ACTION_BEFORE_SAVE,
                            new class extends Operation\Action {
                                public function process(Item $item): Result
                                {
                                    $ufFieldName = \Hfs\Main\Config::getOption('SP_TICKET_FIELD_RESUME_ID');
                                    $itemId = $item->getId();
                                    $isChangedResume = $item->isChanged("$ufFieldName");
                                    $isChangedStage = $item->isChanged("STAGE_ID");
                                    $isChangeTicketBlocked = \Hfs\Customization\Tickets::isChangeTicketBlocked($itemId);
                                    $result = new Result();
                                    if ($isChangeTicketBlocked && $isChangedStage){
                                        $result->addError(new Error("Тикет #" . $item->getId()
                                            . ": <br> Изменение стадии запрещено!!!"));
                                    }
                                    else{
                                        $isChangeResumeBlocked = \Hfs\Customization\Tickets::isChangeResumeBlocked($itemId);
                                        #добавим условие, по которому получим ошибку в случае изменения поля "Резюме"
                                        if (
                                            $isChangedResume
                                            && $isChangeResumeBlocked
                                        ) {
                                            $result->addError(new Error("Тикет #" . $item->getId()
                                                . ": <br> Изменение поля \"Резюме\" запрещено!!!"));
                                        }
                                    }

                                    return $result;
                                }
                            }
                        );
                        return $operation;
                    }
                };
                return $factory;
            }
            return parent::getFactory($entityTypeId);
        }
    };
//подменяем преопределенный контейнер
    DI\ServiceLocator::getInstance()->addInstance('crm.service.container', $container);
}