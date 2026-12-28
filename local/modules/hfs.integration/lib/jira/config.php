<?php
namespace Hfs\Integration\Jira;

class Config{
    public static function getFields($type = 'sd'): array
    {
        return match ($type) {
            'sd' => [
                'TITLE' => [
                    'FIELD' => 'summary',
                    'TYPE' => 'string',
                    'REQUIRED' => true,
                    'DESCRIPTION' => 'Название[TITLE]->Резюме[summary]'
                ],
                'UF_CRM_6_1740582961' => [
                    'FIELD' => 'customfield_10689',
                    'TYPE' => 'string',
                    'REQUIRED' => false,
                    'DESCRIPTION' => 'Резюме[UF_CRM_6_1740582961]->Причина обращения[customfield_10689]'
                ],
                'UF_CRM_6_1753437725604' => [
                    'FIELD' => 'customfield_10690',
                    'TYPE' => 'string',
                    'REQUIRED' => false,
                    'DESCRIPTION' => 'Отдел[UF_CRM_6_1753437725604]->Отдел[customfield_10690]'
                ],
//                'UF_CRM_6_1740585196' => [
//                    'FIELD' => 'customfield_10786',
//                    'TYPE' => 'string',
//                    'REQUIRED' => false,
//                    'DESCRIPTION' => 'Номер заказа[UF_CRM_6_1740585196]->Номер заказа[customfield_10786]'
//                ],
                'CREATED_BY' => [
                    'FIELD' => 'customfield_10692',
                    'TYPE' => 'string',
                    'REQUIRED' => true,
                    'DESCRIPTION' => 'Кем создан[CREATED_BY]->Автор[customfield_10692]'
                ],
                'UF_CRM_6_SD_REQUEST_USER' => [
                    'FIELD' => 'customfield_10854',
                    'TYPE' => 'string',
                    'REQUIRED' => true,
                    'DESCRIPTION' => 'Инициатор запроса в SD[UF_CRM_6_SD_REQUEST_USER]->Инициатор запроса в SD[customfield_10854]'
                ],
                'ASSIGNED_BY_ID' => [
                    'FIELD' => 'assignee',
                    'TYPE' => 'user', // example: array('id' => '712020:4d4dda29-67b3-4a05-853b-7ee8a627cfa7')
                    'REQUIRED' => true,
                    'DESCRIPTION' => 'Ответственный[ASSIGNED_BY_ID]->Исполнитель[assignee] (example: array("id" => "712020:4d4dda29-67b3-4a05-853b-7ee8a627cfa7"))'
                ],
                'UF_CRM_6_SD_EXECUTOR' => [
                    'FIELD' => 'customfield_11017',
                    'TYPE' => 'string',
                    'REQUIRED' => true,
                    'DESCRIPTION' => 'Исполнитель SD[UF_CRM_6_SD_EXECUTOR]->Исполнитель SD[customfield_11017]'
                ],
                'CREATED_TIME' => [
                    'FIELD' => 'customfield_10693',
                    'TYPE' => 'datetime', // example: 2025-08-01
                    'REQUIRED' => false,
                    'DESCRIPTION' => 'Когда создан[CREATED_TIME]->Дата создания[customfield_10693] (format: YYYY-MM-DD)'
                ],
                #todo: Собрать все комментарии по тикету
                'comments' => [
                    'FIELD' => 'customfield_10694',
                    'TYPE' => 'ADF', // ADF (see: Atlassian Document Format)
                    'REQUIRED' => false,
                    'DESCRIPTION' => 'Комментарии[???]->Комментарии[customfield_10694]'
                ],
                'description' => [
                    'FIELD' => 'description',
                    'TYPE' => 'ADF', // ADF (see: Atlassian Document Format)
                    'REQUIRED' => false,
                    'DESCRIPTION' => 'Блок "Информация по заказу" -> Описание[description]'
                ],
            ],
            default => [],
        };
    }
    public static function getDescriptionRow($title, $value = false): array
    {
        $arTitle =  [
            [
                "type" => "text",
                "text" => "$title",
                "marks" => [
                    [
                        "type" => "strong"
                    ]
                ]
            ],
            [
                "type" => "hardBreak"
            ]
        ];
        $arValue =  [

            [
                "type" => "text",
                "text" => "$value"
            ],
            [
                "type" => "hardBreak"
            ]
        ];
        return $value ? array_merge($arTitle, $arValue) : $arTitle;
    }

    /**
     * Преобразует простой текст в минимальный ADF-документ для Jira.
     * @param string $text
     * @return array
     */
    public static function makeAdfText(string $text): array
    {
        // Минимальный ADF: один параграф с текстом
        return [
            'type' => 'doc',
            'version' => 1,
            'content' => [
                [
                    'type' => 'paragraph',
                    'content' => [
                        ['type' => 'text', 'text' => $text],
                    ],
                ],
            ],
        ];
    }
}
