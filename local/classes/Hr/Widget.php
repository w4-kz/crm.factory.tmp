<?php

namespace Hfs\Hr;
use Bitrix\Main\Page\Asset;

class Widget
{
    public static function Init(): void
    {
        global $USER;
        if (!$USER->IsAuthorized())
            return; // Иначе ошибка в форме авторизации
        if (
            str_contains($_SERVER["REQUEST_URI"], "/halykfinservice/")
        ) {
            \CJSCore::init("sidepanel");
            $arJsConfig = [
                'NssHrWidget' => [
                    'js' => '/local/classes/Hr/js/Widget.js',
                    'css' => '/local/classes/Hr/css/Widget.css',
                    'lang' => '/local/classes/Hr/lang/' . LANGUAGE_ID . '/Widget.php',
                    'rel' => [ 'jquery', 'ajax' ]
                ]
            ];
            foreach ( $arJsConfig as $ext => $arExt ) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init([ "NssHrWidget" ]);

            $sessionId = bitrix_sessid();
            $id = 0;
            $editorCfg = array(
                'id' => $id,
                'sessId' => $sessionId,
                'serviceUrl' => '/local/classes/Hr/ajax/Widget.php?' . bitrix_sessid_get(),
                'siteId' => SITE_ID,
                'ownerType' => 'HR',
                'viewMode' => 'HR_WIDGET',
                'viewType' => 'HR_WIDGET_VIEW',
                'isDev' => $USER->GetID() == 230, // developer ID (Bayazi Akhat)
            );

            $config = \CUtil::PhpToJSObject($editorCfg);

            $js = "<script type='text/javascript'>" . "BX.NssHrWidgetOn = {}; BX.ready(function(){BX.NssHrWidgetOn = BX.NssHrWidget.create($id, $config)});" . "</script>";
            Asset::getInstance()->addString($js);
        }
    }

    /**
     * @return array[]
     * @description Структура компании (актуальность: 20260507) для формы заявки на вакансию.
     *
     * 1.    Юридический департамент
     * •    Управление правового сопровождения
     * •    Управление комплаенс контроля
     * 2.    Управление операционными рисками
     * 3.    Управление Human Resources
     * 4.    Управление безопасности
     * 5.    Департамент B2С продаж Halyk Market
     * •    Управление продаж
     * •    Управление маркетинга
     * 6.    Управление аналитики
     * 7.    Департамент IT Halyk Market
     * •    Управление аналитики и администрирования
     * •    Управление разработки
     * 8.    Департамент B2B продаж Halyk Market
     * •    Управление по работе с партнерами
     * •    Управление контент-менеджмента
     * 9.    Департамент развития и продвижения продуктов Halyk Market
     * •    Управление развития продуктов и контроля качества
     * •    Управление продвижения продуктов
     * 10.    Департамент международных проектов
     * 11.    Департамент Halyk Логистика
     * •    Управление бизнес логистики
     * •    Управление логистики
     * 12.    Управление бухгалтерского учета
     * 13.    Финансовое управление
     * 14.    Управление последующего контроля
     * 15.    Административно-хозяйственное управление
     * 16.    Департамент процессинга
     * 17.    Департамент E-commerce
     * •    Управление сопровождения
     * •    Управление развития
 */
    public static function getCompanyStructure(): array
    {
        #todo: id взят из структуры
        $arResult = [
            [
                'id' => 47,
                'name' => 'Юридический департамент',
                'children' => [
                    [
                        'id' => 48,
                        'name' => 'Управление правового сопровождения',
                        'children' => []
                    ],
                    [
                        'id' => 49,
                        'name' => 'Управление комплаенс контроля',
                        'children' => []
                    ],
                ]
            ],
            [
                'id' => 50,
                'name' => 'Управление операционными рисками',
                'children' => []
            ],
            [
                'id' => 51,
                'name' => 'Управление Human Resources',
                'children' => []
            ],
            [
                'id' => 52,
                'name' => 'Управление безопасности',
                'children' => []
            ],
            [
                'id' => 35,
                'name' => 'Департамент B2С продаж Halyk Market',
                'children' => [
                    [
                        'id' => 36,
                        'name' => 'Управление продаж',
                        'children' => []
                    ],
                    [
                        'id' => 37,
                        'name' => 'Управление маркетинга',
                        'children' => []
                    ],
                ]
            ],
            [
                'id' => 53,
                'name' => 'Управление аналитики',
                'children' => []
            ],
            [
                'id' => 22,
                'name' => 'Департамент IT Halyk Market',
                'children' => [
                    [
                        'id' => 23,
                        'name' => 'Управление аналитики и администрирования',
                        'children' => []
                    ],
                    [
                        'id' => 24,
                        'name' => 'Управление разработки',
                        'children' => []
                    ],
                ]
            ],
            [
                'id' => 26,
                'name' => 'Департамент B2B продаж Halyk Market',
                'children' => [
                    [
                        'id' => 20,
                        'name' => 'Управление по работе с партнерами',
                        'children' => []
                    ],
                    [
                        'id' => 28,
                        'name' => 'Управление контент-менеджмента',
                        'children' => []
                    ],
                ]
            ],
            [
                'id' => 29,
                'name' => 'Департамент развития и продвижения продуктов Halyk Market',
                'children' => [
                    [
                        'id' => 16,
                        'name' => 'Управление развития продуктов и контроля качества',
                        'children' => []
                    ],
                    [
                        'id' => 30,
                        'name' => 'Управление продвижения продуктов',
                        'children' => []
                    ],
                ]
            ],
            [
                'id' => 31,
                'name' => 'Департамент международных проектов',
                'children' => []
            ],
            [
                'id' => 32,
                'name' => 'Департамент Halyk Логистика',
                'children' => [
                    [
                        'id' => 33,
                        'name' => 'Управление бизнес логистики',
                        'children' => []
                    ],
                    [
                        'id' => 34,
                        'name' => 'Управление логистики',
                        'children' => []
                    ],
                ]
            ],
            [
                'id' => 38,
                'name' => 'Управление бухгалтерского учета',
                'children' => []
            ],
            [
                'id' => 39,
                'name' => 'Финансовое управление',
                'children' => []
            ],
            [
                'id' => 40,
                'name' => 'Управление последующего контроля',
                'children' => []
            ],
            [
                'id' => 41,
                'name' => 'Административно-хозяйственное управление',
                'children' => []
            ],
            [
                'id' => 42,
                'name' => 'Департамент процессинга',
                'children' => []
            ],
            [
                'id' => 43,
                'name' => 'Департамент E-commerce',
                'children' => [
                    [
                        'id' => 45,
                        'name' => 'Управление сопровождения',
                        'children' => []
                    ],
                    [
                        'id' => 44,
                        'name' => 'Управление развития',
                        'children' => []
                    ],
                ]
            ],
        ];
        return $arResult;
    }
}
