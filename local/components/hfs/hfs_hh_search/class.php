<?php
use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Config\Option;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsHhSearch extends CBitrixComponent
{
    private \Bitrix\Main\HttpRequest $_request;

    private function checkModules(): void
    {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM module not found');
        }
        if (!Loader::includeModule('iblock')) {
            throw new \Exception('Iblock module not found');
        }
        if (!Loader::includeModule('intranet')) {
            throw new \Exception('Intranet module not found');
        }
    }

    public function onPrepareComponentParams($arParams)
    {
        $arParams['PER_PAGE'] = (int)($arParams['PER_PAGE'] ?? 20);
        if ($arParams['PER_PAGE'] <= 0) $arParams['PER_PAGE'] = 20;

        $arParams['DEFAULT_AREA'] = (int)($arParams['DEFAULT_AREA'] ?? 160); // Алматы
        if ($arParams['DEFAULT_AREA'] <= 0) $arParams['DEFAULT_AREA'] = 160;

        $arParams['IBLOCK_CODE'] = (string)($arParams['IBLOCK_CODE'] ?? 'VACANCY_RESUME');

        return $arParams;
    }

    public function executeComponent()
    {
        $this->checkModules();
        $this->_request = Application::getInstance()->getContext()->getRequest();

        $this->arResult = [
            'ERROR' => '',
            'CARD_ID' => (int)($this->_request->get('cardId') ?? 0),
            'AREAS' => $this->getAreas(),
            'FORM' => [
                'text' => (string)($this->_request->get('text') ?? ''),
                'area' => (int)($this->_request->get('area') ?? $this->arParams['DEFAULT_AREA']),
                'experience' => (string)($this->_request->get('experience') ?? ''),
                'salary' => (string)($this->_request->get('salary') ?? ''),
                'page' => max(0, (int)($this->_request->get('page') ?? 0)),
            ],
            'SEARCH_REQUESTED' => $this->_request->get('text') !== null,
            'ITEMS' => [],
            'PAGINATION' => [
                'current' => 0,
                'total' => 0,
                'baseUrl' => strtok($_SERVER['REQUEST_URI'], '?'),
                'query' => $_GET,
            ],
        ];

        // токен
        $moduleId = 'hfs.integration';
        $accessToken = (string)Option::get($moduleId, 'hh_api_access_token', '');
        if ($accessToken === '') {
            $this->arResult['ERROR'] = '❌ Требуется настройка в модуле интеграции';
            $this->includeComponentTemplate();
            return;
        }
        $this->arResult['ACCESS_TOKEN'] = $accessToken;

        // Если поиск ещё не запускали — просто форма
        if (!$this->arResult['SEARCH_REQUESTED']) {
            $this->includeComponentTemplate();
            return;
        }

        // Если text пустой, HH обычно вернет ошибку/пусто — оставим как есть (но можно подсказать)
        // Делаем запрос
        try {
            $data = $this->fetchFromHh($accessToken, $this->arResult['FORM']);
        } catch (\Throwable $e) {
            $this->arResult['ERROR'] = 'Ошибка запроса: ' . $e->getMessage();
            $this->includeComponentTemplate();
            return;
        }

        if (isset($data['errors'])) {
            $this->arResult['ERROR'] = 'Ошибка API: ' . htmlspecialcharsbx(json_encode($data, JSON_UNESCAPED_UNICODE));
            $this->includeComponentTemplate();
            return;
        }

        // Ограничение по страницам (HH максимум 2000 результатов)
        $perPage = (int)$this->arParams['PER_PAGE'];
        $maxApiPages = (int)floor(2000 / $perPage);

        $pages = (int)($data['pages'] ?? 0);
        if ($pages > $maxApiPages) {
            $pages = $maxApiPages;
            $data['pages'] = $pages;
        }

        $currentPage = (int)($data['page'] ?? $this->arResult['FORM']['page']);
        if ($pages > 0 && $this->arResult['FORM']['page'] >= $pages) {
            // как в исходнике: редирект на последнюю доступную страницу
            $q = $_GET;
            $q['page'] = $pages - 1;
            LocalRedirect(strtok($_SERVER['REQUEST_URI'], '?') . '?' . http_build_query($q));
        }

        $items = (array)($data['items'] ?? []);
        if (!empty($items)) {
            $items = $this->enrichItems($items);
        }

        $this->arResult['ITEMS'] = $items;
        $this->arResult['PAGINATION']['current'] = $currentPage;
        $this->arResult['PAGINATION']['total'] = $pages;

        $this->includeComponentTemplate();
    }

    /**
     * @param string $accessToken
     * @param array $form
     * @return array
     * @description описание параметров:
     * #    https://api.hh.ru/openapi/redoc#tag/Poisk-rezyume/operation/search-for-resumes
     * #    https://hh.ru/article/1175#simple-search
     * #    https://api.hh.ru/openapi/redoc#tag/Obshie-spravochniki/operation/get-dictionaries
     */
    private function fetchFromHh(string $accessToken, array $form): array
    {
       /**
          описание параметров:
        # @source: https://api.hh.ru/openapi/redoc#tag/Obshie-spravochniki/operation/get-dictionaries
        # @see:
        #    - resume_search_logic,
        #    - resume_search_fields,
        #    - resume_search_order,
        #    - resume_search_relocation
        */
        $params = [
            'text' => $form['text'],
            'area' => $form['area'] ?: $this->arParams['DEFAULT_AREA'],
            'per_page' => (int)$this->arParams['PER_PAGE'],
            'page' => (int)$form['page'],
            'with_job_search_status' => true,

            # Тонкие настройки поиска.
            /**
             * Для тонкой настройки по фразе можно использовать параметры
             * text.logic, text.field, text.period.
             * При использовании дополнительных text.* полей,
             * необходимо указывать весь набор (триаду) параметров
             * пример использования: https://api.hh.ru/openapi/redoc#tag/Poisk-rezyume/Primery-poiskovyh-zaprosov
             */
            /**
             * "resume_search_logic": [
             * {
             * "id": "all",
             * "name": "Все слова встречаются"
             * },
             * {
             * "id": "any",
             * "name": "Любое из слов встречается"
             * },
             * {
             * "id": "phrase",
             * "name": "Точная фраза встречается"
             * },
             * {
             * "id": "except",
             * "name": "Не встречаются"
             * }
             * ],
             */
            'text.logic' => 'all', // "Все слова встречаются"

            /**
             * "resume_search_fields": [
             * {
             * "id": "everywhere",
             * "name": "везде"
             * },
             * {
             * "id": "title",
             * "name": "в названии резюме"
             * },
             * {
             * "id": "education",
             * "name": "в образовании"
             * },
             * {
             * "id": "skills",
             * "name": "в ключевых навыках"
             * },
             * {
             * "id": "experience",
             * "name": "в опыте работы"
             * },
             * {
             * "id": "experience_company",
             * "name": "в компаниях и отраслях"
             * },
             * {
             * "id": "experience_position",
             * "name": "в должностях"
             * },
             * {
             * "id": "experience_description",
             * "name": "в обязанностях"
             * }
             * ],
             */
            'text.field' => 'title', // "в названии резюме"

            /**
             * text.period [string]
             * Период опыта работы.
             *
             * Параметр имеет смысл только при text.field равным одному из значений:
             * experience, experience_company, experience_position, experience_description,
             * но указывать его необходимо всегда при указании других text.*.
             * Если параметр не имеет смысла, то его значение можно оставить пустым
             */
            'text.period' => 'all_time',

            /**
             * "resume_search_order": [
             * {
             * "id": "publication_time",
             * "name": "по дате изменения"
             * },
             * {
             * "id": "salary_desc",
             * "name": "по убыванию зарплат"
             * },
             * {
             * "id": "salary_asc",
             * "name": "по возрастанию зарплаты"
             * },
             * {
             * "id": "relevance",
             * "name": "по соответствию"
             * }
             * ],
             */
            'order_by' => 'relevance', // по релевантности

            /**
             * "resume_search_relocation": [
             * {
             * "id": "living_or_relocation",
             * "name": "Живут в указанном регионе или готовы переехать в него"
             * },
             * {
             * "id": "living",
             * "name": "Живут в указанном регионе"
             * },
             * {
             * "id": "living_but_relocation",
             * "name": "Живут в указанном регионе и готовы к переезду куда-либо"
             * },
             * {
             * "id": "relocation",
             * "name": "Не живут в указанном регионе, но готовы переехать в него"
             * }
             * ],
             */
            'relocation' => 'living', // "Живут в указанном регионе" поле `area`
        ];

        if ($form['experience'] !== '') $params['experience'] = $form['experience'];
        if ($form['salary'] !== '') $params['salary'] = $form['salary'];

        $url = 'https://api.hh.kz/resumes?' . http_build_query($params);

        $http = new HttpClient();
        $http->setHeader('Authorization', 'Bearer ' . $accessToken);
        $http->setHeader('User-Agent', 'BitrixEmployerIntegration/1.0');

        $response = $http->get($url);
        $data = json_decode((string)$response, true);

        if (!is_array($data)) {
            throw new \RuntimeException('Некорректный ответ API HH');
        }

        return $data;
    }

    private function enrichItems(array $items): array
    {
        // Соберём id резюме
        $hhIds = [];
        foreach ($items as $r) {
            if (!empty($r['id'])) $hhIds[] = (string)$r['id'];
        }
        $hhIds = array_values(array_unique($hhIds));

        // Найдём в инфоблоке (одним запросом)
        $existsMap = []; // hh_id => TIMESTAMP_X
        if (!empty($hhIds)) {
            $iblockId = \Hfs\Utils\Helper\General::getIbIdByCode($this->arParams['IBLOCK_CODE']);
            if ((int)$iblockId > 0) {
                $arFilter = [
                    'IBLOCK_ID' => (int)$iblockId,
                    'ACTIVE' => 'Y',
                    'PROPERTY_HH_CANDIDATE_ID' => $hhIds,
                ];

                $res = \CIBlockElement::GetList(
                    [],
                    $arFilter,
                    false,
                    false,
                    ['ID', 'TIMESTAMP_X', 'PROPERTY_HH_CANDIDATE_ID']
                );

                while ($row = $res->GetNext()) {
                    $hhId = (string)($row['PROPERTY_HH_CANDIDATE_ID_VALUE'] ?? '');
                    if ($hhId !== '') {
                        $existsMap[$hhId] = (string)($row['TIMESTAMP_X'] ?? '');
                    }
                }
            }
        }

        // Проставим derived поля, чтобы в шаблоне было просто
        foreach ($items as &$r) {
            $hhId = (string)($r['id'] ?? '');
            $r['_CRM_MODIFIED_DATE'] = $existsMap[$hhId] ?? null;

            $statusId = (string)($r['job_search_status']['id'] ?? '');
            $r['_HH_STATUS_ID'] = $statusId;
            $r['_HH_STATUS_NAME'] = (string)($r['job_search_status']['name'] ?? '—');

            $months = (int)($r['total_experience']['months'] ?? 0);
            $r['_EXP_YEARS'] = $months > 0 ? floor($months / 12) : null;

            $r['_PHOTO'] = (string)($r['photo']['medium'] ?? '');
        }
        unset($r);

        return $items;
    }

    private function getAreas(): array
    {
        // Города Казахстана (ID как в hh.kz) — как в исходнике
        return [
            159 => 'Астана',
            160 => 'Алматы',
            205 => 'Шымкент',
            161 => 'Актобе',
            162 => 'Атырау',
            163 => 'Караганда',
            164 => 'Кокшетау',
            165 => 'Костанай',
            166 => 'Кызылорда',
            167 => 'Павлодар',
            168 => 'Петропавловск',
            169 => 'Семей',
            170 => 'Талдыкорган',
            171 => 'Тараз',
            172 => 'Уральск',
            173 => 'Усть-Каменогорск',
            174 => 'Экибастуз',
            175 => 'Темиртау',
            176 => 'Жезказган',
            177 => 'Балхаш',
            178 => 'Актау',
            179 => 'Туркестан',
            180 => 'Риддер',
            181 => 'Кентау',
            182 => 'Сарыагаш',
            183 => 'Щучинск',
            184 => 'Боралдай',
            185 => 'Арыс',
            186 => 'Степногорск',
            187 => 'Капшагай',
            188 => 'Ленгер',
            189 => 'Шу',
            190 => 'Жетысай',
            191 => 'Есик',
            192 => 'Арал',
            193 => 'Байконур',
            194 => 'Кульсары',
            195 => 'Каскелен',
            196 => 'Шахтинск',
            197 => 'Сатпаев',
        ];
    }
}
