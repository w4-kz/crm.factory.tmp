<?php
use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\LoaderException;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Engine\Contract\Controllerable;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsHrHhSearch extends \CBitrixComponent implements Controllerable
{
    private \Bitrix\Main\HttpRequest $_request;
    private static array $arAreas = [];
    private static null|string $accessToken = null;

    /**
     * @throws LoaderException
     * @throws Exception
     */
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

    /**
     * @throws LoaderException
     */
    public function executeComponent(): void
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
        $accessToken = self::getToken();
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
    private function fetchFromHh(string $accessToken, array $form, $field = 'title'): array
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
            'text.field' => $field, //'title'- "в названии резюме" | everywhere - везде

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

    // $arAreas
    private static function getAreas(): array
    {
        if (!empty(self::$arAreas))
            return self::$arAreas;

        $firstItems = [
            40=> 'Весь Казахстан',
            160 => 'Алматы',
            159 => 'Астана',
            205 => 'Шымкент',
        ];
        $firstItemsIDs = array_keys($firstItems);
        $areasData = (new CHfsHrHhSearch)->getAreasFromHH();
        $arRes1 = $firstItems;
        $arRes2 = [];
        foreach ($areasData as $area) {
            $id = (int)($area['id'] ?? 0);
            if(in_array($id, $firstItemsIDs))
                continue;
            $arRes2[$id] = $area['name'];
        }
        $arResult = $arRes1 + $arRes2;
        self::$arAreas = $arResult;
        return self::$arAreas;
    }
    private function getAreasFromHH(): array
    {
        $parenId = 40; // Казахстан

        $url = 'https://api.hh.kz/areas';
        $accessToken = self::getToken();
        $http = new HttpClient();
        $http->setHeader('Authorization', 'Bearer ' . $accessToken);
        $http->setHeader('User-Agent', 'BitrixEmployerIntegration/1.0');

        $response = $http->get($url);
        $data = json_decode((string)$response, true);

        if (!is_array($data)) {
            throw new \RuntimeException('Некорректный ответ API HH');
        }
        $arResult = [];
        foreach ($data as $r) {
            $id = (int)($r['id'] ?? 0);
            if($id == $parenId) {
                $arResult = $r['areas'];
                break;
            }
        }
        return $arResult;
    }
    private static function getToken(): string
    {
        if(self::$accessToken !== null)
            return self::$accessToken;

        $moduleId = 'hfs.integration';
        $accessToken = (string)Option::get($moduleId, 'hh_api_access_token', '');
        self::$accessToken = $accessToken;
        return self::$accessToken;
    }
    /**
     * @description Старая версия getAreas
     * @return string[]
     * ACHTUNG!!! ID не соответствуют тому что возвращает API
     */
    private function getAreasOld(): array
    {
        // Города Казахстана (ID как в hh.kz) — как в исходнике
        return [
            40 => 'Весь Казахстан',
            160 => 'Алматы',
            159 => 'Астана',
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

    public function configureActions(): array
    {
        // TODO: Implement configureActions() method.
        return [];
    }
    // Метод-действие (ajaxAction)
    public function sendFormAction($data, $page = 0): array
    {
        // токен
        $accessToken = self::getToken();

        $field = 'title';
        foreach ($data as $dat){
            switch ($dat['name']){
                case 'cardId':
                    $cardId = (int)$dat['value'];
                    break;
                case 'text':
                    $text = $dat['value'];
                    break;
                case 'area':
                    $area = $dat['value'];
                    break;
                case 'experience':
                    $experience = $dat['value'];
                    break;
                case 'all_fields':
                    $field = ($dat['value'] == '1')? 'everywhere': 'title';
                    break;
                default:
                    break;
            }
        }
        $page = (int)$page;
        $FORM = [
            'text' => (string)($text ?? ''),
            'area' => (int)($area ?? $this->arParams['DEFAULT_AREA']),
            'experience' => (string)($experience ?? ''),
            'salary' => '',
            'page' => $page,
        ];

        try {
            $hhData = $this->fetchFromHh($accessToken, $FORM, $field);
            //$result = $this->enrichItems($hhData['items']);
            $items = (array)($hhData['items'] ?? []);
            if (!empty($items)) {
                $items = $this->enrichItems($items);
            }
        } catch (\Throwable $e) {
            $err = 'Ошибка запроса: ' . $e->getMessage();

            return ['status' => 'error', 'data' => $data, 'error' =>  $err];
        }
        # pagination
        $p['total'] = $hhData['pages'] ?? 0;
        $p['current'] = $hhData['page'] ?? 0;
        //$p['current'] = 1;
        $p['per_page'] = $hhData['per_page'] ?? 20;
        return [
            'status' => 'success',
            'data' => $data,
            'page' => $page,
            'error' =>  '',
            '$items' =>  $items,
            'html' => self::prepareHtml($items, $p),
            '$hhData' =>  $hhData,
        ];
    }
    private function prepareHtml($items, $p): false|string
    {
        $noPhoto = self::getNoPhoto();
        ob_start();
        foreach ($items as $r) {
            $fio = trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
            $title = htmlspecialcharsbx($r['title'] ?? '');
            $areaName = htmlspecialcharsbx($r['area']['name'] ?? '');
            $age = htmlspecialcharsbx((string)($r['age'] ?? ''));

            $expYears = $r['_EXP_YEARS'] ?? null;
            $exp = ($expYears !== null) ? ((int)$expYears . ' лет') : '—';

            $salary = isset($r['salary']['amount'])
                ? number_format((float)$r['salary']['amount'], 0, '.', ' ') . ' ' . ($r['salary']['currency'] ?? '')
                : 'по договорённости';

            $id = htmlspecialcharsbx((string)($r['id'] ?? ''));
            $detailUrl = "/local/page/hh/hh_detail.php?id={$id}";

            $photo = (string)($r['_PHOTO'] ?? '');
            if ($photo === '') $photo = $noPhoto;

            $photoSafe   = htmlspecialcharsbx($photo);
            $noPhotoSafe = htmlspecialcharsbx($noPhoto);

            $modifiedDate = $r['_CRM_MODIFIED_DATE'] ?? null;

            $hhStatusId   = (string)($r['_HH_STATUS_ID'] ?? '');
            $hhStatusName = (string)($r['_HH_STATUS_NAME'] ?? '—');
            $hhStatusSafe = htmlspecialcharsbx($hhStatusName);

            $statusClass = 'hh-status ' . ($hhStatusId ? ('hh-status--' . htmlspecialcharsbx($hhStatusId)) : 'hh-status--unknown');

            $cardClass = $modifiedDate ? 'hh-resume-card hh-exists' : 'hh-resume-card';
            $crmUpdatedClass = $modifiedDate ? 'crm-updated modify-date' : 'crm-updated';

            $updatedAt = '';
            if (!empty($r['updated_at'])) {
                $ts = strtotime((string)$r['updated_at']);
                if ($ts) $updatedAt = date('d.m.Y', $ts);
            }

            $crmUpdated = '';
            if ($modifiedDate) {
                $ts2 = strtotime((string)$modifiedDate);
                if ($ts2) $crmUpdated = date('d.m.Y', $ts2);
            }

            $altUrl = htmlspecialcharsbx((string)($r['alternate_url'] ?? ''));

            echo "
            <div class='{$cardClass}'>
                <div class='hh-top'>
                    <div class='hh-photo'>
                        <img src='{$photoSafe}' alt='' loading='lazy'
                             onerror=\"this.onerror=null;this.src='{$noPhotoSafe}';\">
                    </div>
                    <div class='hh-info'>
                        <a href='{$detailUrl}' class='hh-title hh-btn-detail'>{$title}</a>
                        <div class='hh-meta'>".htmlspecialcharsbx($fio)." {$age} ".getMessage("YEARS_CARD")." — {$areaName}</div>
                        <div class='hh-meta'>".getMessage("EXPERIENCE_CARD")." {$exp}</div>
                        <div class='{$statusClass}'>{$hhStatusSafe}</div>
                        <div class='hh-updated'>".getMessage("HH_UPDATED_CARD")." {$updatedAt}</div>
                        <div class='{$crmUpdatedClass}'>".getMessage("CRM_UPDATED_CARD")." {$crmUpdated}</div>
                    </div>
                </div>
                <div class='hh-bottom'>
                    <div class='hh-salary'>".htmlspecialcharsbx($salary)."</div>
                    <div class='hh-buttons'>
                        <a href='{$detailUrl}' class='hh-btn hh-btn-detail'>".getMessage("DETAIL_CARD")."</a>
                        <a href='{$altUrl}' target='_blank' class='hh-btn'>".getMessage("HH_BTN_CARD")."</a>
                    </div>
                </div>
            </div>";
        }

        // Пагинация
        $totalPages = (int)($p['total'] ?? 0);

        // Ограничение по страницам (HH максимум 2000 результатов)
        $perPage = (int)$this->arParams['PER_PAGE'];
        $maxApiPages = (int)floor(2000 / $perPage);
        if($totalPages > 100) $totalPages = $maxApiPages;

        $currentPage = (int)($p['current'] ?? 0);
        if ($totalPages > 1) {
            $baseUrl = (string)($p['baseUrl'] ?? strtok($_SERVER['REQUEST_URI'], '?'));
            $queryParams = (array)($p['query'] ?? $_GET);

            echo '<div class="hh-pagination">';

            if ($currentPage > 0) {
                $pPage = $currentPage - 1;
                echo '<span data-p="' . $pPage . '" class="hh-page-arrow hfs-data-p">‹</span>';
            }

            $start = max(0, $currentPage - 3);
            $end = min($totalPages - 1, $currentPage + 4);

            if ($start > 0) {
                $pPage = 0;
                echo '<span data-p="' . $pPage . '" class="hh-page-num hfs-data-p">1</span>';
                if ($start > 1) echo '<span class="hh-page-dots">...</span>';
            }

            for ($i = $start; $i <= $end; $i++) {
                $pPage = $i;
                $active = ($i === $currentPage) ? 'active' : 'hfs-data-p';
                echo '<span data-p="' . $pPage . '" class="hh-page-num '.$active.'">'.($i + 1).'</span>';
            }

            if ($end < $totalPages - 1) {
                if ($end < $totalPages - 2) echo '<span class="hh-page-dots">...</span>';
                $pPage = $totalPages - 1;
                echo '<span data-p="' . $pPage . '" class="hh-page-num hfs-data-p">'.$totalPages.'</span>';
            }

            if ($currentPage < $totalPages - 1) {
                $pPage = $currentPage + 1;
                echo '<span data-p="' . $pPage . '" class="hh-page-arrow hfs-data-p">›</span>';
            }

            echo '</div>';
        }
        return ob_get_clean();

    }
    private static function getNoPhoto(): string
    {
        $noPhotoSvg = <<<'SVG'
<svg viewBox="0 0 102 102" xmlns="http://www.w3.org/2000/svg">
  <circle cx="51" cy="51" r="51" fill="#2ecc71"></circle>
  <g transform="translate(23,20) scale(2)">
    <path fill="#fff" d="M25.197 29.5091C26.5623 29.0513 27.3107 27.5994 27.0337 26.1625L26.6445 24.143C26.4489 22.8806 25.0093 21.4633 21.7893 20.6307C20.6983 20.3264 19.6613 19.8546 18.7152 19.232C18.5082 19.1138 18.5397 18.0214 18.5397 18.0214L17.5026 17.8636C17.5026 17.7749 17.4139 16.4649 17.4139 16.4649C18.6548 16.048 18.5271 13.5884 18.5271 13.5884C19.3151 14.0255 19.8283 12.0791 19.8283 12.0791C20.7604 9.37488 19.3642 9.53839 19.3642 9.53839C19.6085 7.88753 19.6085 6.20972 19.3642 4.55887C18.7435 -0.917471 9.39785 0.569216 10.506 2.35777C7.77463 1.85466 8.39788 8.06931 8.39788 8.06931L8.99031 9.67863C8.16916 10.2112 8.33041 10.8225 8.51054 11.5053C8.58564 11.7899 8.66401 12.087 8.67586 12.396C8.73309 13.9469 9.68211 13.6255 9.68211 13.6255C9.7406 16.1851 11.0028 16.5184 11.0028 16.5184C11.2399 18.1258 11.0921 17.8523 11.0921 17.8523L9.9689 17.9881C9.9841 18.3536 9.95432 18.7197 9.88022 19.078C9.2276 19.3688 8.82806 19.6003 8.43247 19.8294C8.0275 20.064 7.62666 20.2962 6.9627 20.5873C4.42693 21.6985 1.8838 22.3205 1.39387 24.2663C1.28119 24.7138 1.1185 25.4832 0.962095 26.2968C0.697567 27.673 1.44264 29.0328 2.74873 29.4755C5.93305 30.5548 9.46983 31.1912 13.2024 31.2728H14.843C18.5367 31.192 22.0386 30.5681 25.197 29.5091Z"/>
  </g>
</svg>
SVG;

        return 'data:image/svg+xml;base64,' . base64_encode($noPhotoSvg);
    }
}
