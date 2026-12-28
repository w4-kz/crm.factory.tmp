<?php if ( !defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true ) die();

use Bitrix\Main\Error;
use Bitrix\Main\Result;
use Bitrix\Crm\Item;
use Bitrix\Crm\Service;
use Bitrix\Crm\Service\Operation;
use Bitrix\Main\DI;
use Bitrix\Main\Loader;
# ID смарт процесса: Тикеты
const SP_TICKET_ENTITY_TYPE_ID = 1050;
if (Loader::includeModule('crm') && Loader::includeModule('hfs.main'))
{
    #переопределим контейнер, что бы была возможность переопределить любой метод контейнера
    $container = new class extends Service\Container {
        #переопределим фабрику, установив проверку работы нашего кода, только для необходимого смарт-процесса
        public function getFactory(int $entityTypeId): ?Service\Factory
        {
            if (defined('SP_TICKET_ENTITY_TYPE_ID') && $entityTypeId === SP_TICKET_ENTITY_TYPE_ID)
            {
                #получим orm-объект смарт-процесса по его $entityTypeId
                $type = $this->getTypeByEntityTypeId($entityTypeId);
                #подменим фабрику
                $factory = new class($type) extends Service\Factory\Dynamic {
                    #переопределим метод
                    public function getUpdateOperation(Item $item, $context = null): Operation\Update
                    {
                        #получим операции сущности
                        $operation = parent::getUpdateOperation($item, $context);
                        #добавим дополнительное действие, перед сохранением элемента
                        return $operation->addAction(
                            Operation::ACTION_BEFORE_SAVE,
                            new class extends Operation\Action {
                                public function process(Item $item): Result
                                {
                                    $ufFieldName = \Hfs\Main\Config::getOption('SP_TICKET_FIELD_RESUME_ID');
                                    $itemId = $item->getId();
                                    $isChangedResume = $item->isChanged("$ufFieldName");
                                    $isChangeResumeBlocked = \Hfs\Customization\Tickets::isChangeResumeBlocked($itemId);
                                    $result = new Result();
                                    #добавим условие, по которому получим ошибку в случае изменения поля "Резюме"
                                    if (
                                        $isChangedResume
                                        && $isChangeResumeBlocked
                                    ) {
                                        $result->addError(new Error("Тикет #" . $item->getId()
                                            . ": <br> Изменение поля \"Резюме\" запрещено"));
                                    }
                                    return $result;
                                }
                            }
                        );
                    }
                };
                return $factory;
            }
            return parent::getFactory($entityTypeId);
        }
    };
    # подменяем преопределенный контейнер
    DI\ServiceLocator::getInstance()->addInstance('crm.service.container', $container);
}