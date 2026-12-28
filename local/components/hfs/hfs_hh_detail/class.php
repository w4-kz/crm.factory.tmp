<?php

use Bitrix\Main\ArgumentException;
use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\Json;
use Bitrix\Crm\Service\Container;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsHhDetail extends CBitrixComponent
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
    }

    public function onPrepareComponentParams($arParams)
    {
        $arParams['IBLOCK_CODE'] = (string)($arParams['IBLOCK_CODE'] ?? 'VACANCY_RESUME');

        // стадия "открытые заявки"
        $arParams['OPEN_STAGE_ID'] = (string)($arParams['OPEN_STAGE_ID'] ?? 'DT1058_19:NEW');

        // имена UF в кандидате
        $arParams['UF_HH_ID']      = (string)($arParams['UF_HH_ID'] ?? 'UF_CRM_9_HH_ID');
        $arParams['UF_CONTACTS']   = (string)($arParams['UF_CONTACTS'] ?? 'UF_CRM_9_CONTACTS');
        $arParams['UF_LINK_HH']    = (string)($arParams['UF_LINK_HH'] ?? 'UF_CRM_9_LINK_HH');

        // свойства инфоблока
        $arParams['PROP_CANDIDATE_CARD'] = (string)($arParams['PROP_CANDIDATE_CARD'] ?? 'VACANCY_CANDIDATE_CARD');
        $arParams['PROP_JSON']           = (string)($arParams['PROP_JSON'] ?? 'JSON');
        $arParams['PROP_SALARY']         = (string)($arParams['PROP_SALARY'] ?? 'SALARY');
        $arParams['PROP_HH_CANDIDATE_ID']= (string)($arParams['PROP_HH_CANDIDATE_ID'] ?? 'HH_CANDIDATE_ID');
        $arParams['PROP_LAST_NAME']= (string)($arParams['PROP_LAST_NAME'] ?? 'LAST_NAME');
        $arParams['PROP_FIRST_NAME']= (string)($arParams['PROP_FIRST_NAME'] ?? 'FIRST_NAME');
        $arParams['PROP_MIDDLE_NAME']= (string)($arParams['PROP_MIDDLE_NAME'] ?? 'MIDDLE_NAME');
        $arParams['PROP_PHONE']= (string)($arParams['PROP_PHONE'] ?? 'PHONE');
        $arParams['PROP_EMAIL']= (string)($arParams['PROP_EMAIL'] ?? 'EMAIL');
        $arParams['PROP_LAST_JOB_POSITION']= (string)($arParams['PROP_LAST_JOB_POSITION'] ?? 'LAST_JOB_POSITION');
        $arParams['PROP_LAST_JOB_COMPANY']= (string)($arParams['PROP_LAST_JOB_COMPANY'] ?? 'LAST_JOB_COMPANY');
        $arParams['PROP_DATE_OF_BIRTH']= (string)($arParams['PROP_DATE_OF_BIRTH'] ?? 'DATE_OF_BIRTH');
        $arParams['PROP_FILE']= (string)($arParams['PROP_FILE'] ?? 'FILE');
        $arParams['PROP_FILE_NAME']= (string)($arParams['PROP_FILE_NAME'] ?? 'FILE_NAME');

        return $arParams;
    }

    public function executeComponent()
    {
        $this->checkModules();
        $this->_request = Application::getInstance()->getContext()->getRequest();

        global $APPLICATION;

        $resumeId = (string)($this->_request->get('id') ?? '');
        $resumeId = htmlspecialcharsbx($resumeId);

        $cardId = (int)($this->_request->get('cardId') ?? 0);
        $showContacts = ((string)($this->_request->get('show') ?? '') === 'Y');

        $moduleId = 'hfs.integration';

        $api = [
            'access_token' => (string)Option::get($moduleId, 'hh_api_access_token', ''),
            'crm_hfs_hr_candidate_database' => (string)Option::get($moduleId, 'hh_api_crm_hfs_hr_candidate_database', ''),
            'crm_hfs_hr_recruitment'        => (string)Option::get($moduleId, 'hh_api_crm_hfs_hr_recruitment', ''),
        ];

        $this->arResult = [
            'ERROR' => '',
            'RESUME_ID' => $resumeId,
            'CARD_ID' => $cardId,
            'SHOW_CONTACTS' => $showContacts,
            'API' => $api,
            'WITH_CONTACT_URL' => null,
            'DATA' => [],
            'IBLOCK_ID' => 0,
            'EXISTING_IBLOCK_ELEMENT_ID' => 0,
            'MODIFIED_DATE' => null,
            'OPEN_VACANCIES' => [],
            'OPEN_VACANCIES_JS' => [],
            'SELECTED_VACANCY_IDS' => $cardId ? [(int)$cardId] : [],
            'ADD_RESULT' => [
                'created' => [],
                'skipped' => [],
                'errors'  => [],
            ],
            'SHOW_CONTACTS_URL' => '',
            'RESUME_HTML' => '',
        ];

        if ($resumeId === '') {
            $this->arResult['ERROR'] = '❌ Не передан параметр id';
            $this->includeComponentTemplate();
            return;
        }

        if ($api['access_token'] === '') {
            $this->arResult['ERROR'] = '❌ Требуется настройка в модуле интеграции';
            $this->includeComponentTemplate();
            return;
        }

        // IBLOCK_ID
        $iblockId = (int)\Hfs\Utils\Helper\General::getIbIdByCode($this->arParams['IBLOCK_CODE']);
        $this->arResult['IBLOCK_ID'] = $iblockId;

        // 1) получаем резюме (без контактов)
        try {
            $data = $this->fetchResume($api['access_token'], $resumeId);
        } catch (\Throwable $e) {
            $this->arResult['ERROR'] = 'Ошибка получения резюме: ' . $e->getMessage();
            $this->includeComponentTemplate();
            return;
        }

        if (isset($data['errors'])) {
            $this->arResult['ERROR'] = 'Ошибка при получении данных: ' . htmlspecialcharsbx(Json::encode($data, JSON_UNESCAPED_UNICODE));
            $this->includeComponentTemplate();
            return;
        }

        $downloadPdfUrl = (string)($data['download']['pdf']['url'] ?? '');

        $downloadType = (string)($this->_request->get('download') ?? '');
        if ($downloadType !== '' && check_bitrix_sessid()) {
            if ($downloadType === 'pdf' && $downloadPdfUrl !== '') {

                $fileName = $this->buildResumeFilename($data, 'pdf');
                $hhId = (string)($data['id'] ?? $resumeId);

                // 1) если файл уже сохранён в ИБ — отдаём его
                if ($iblockId > 0 && $hhId !== '') {
                    $saved = $this->findIblockResumeFile($iblockId, $hhId);

                    if (!empty($saved['FILE_ID'])) {
                        $this->streamIblockFile((int)$saved['FILE_ID'], (string)($saved['FILE_NAME'] ?: $fileName));
                        return;
                    }

                    // 2) если элемент есть, но файла нет — скачиваем, сохраняем и отдаём
                    if (!empty($saved['ELEMENT_ID'])) {
                        $err = '';
                        $body = $this->fetchBinary($api['access_token'], $downloadPdfUrl, $err);

                        if ($body !== null) {
                            $fileArr = $this->makeFileArrayFromBody($body, $fileName, 'application/pdf');

                            CIBlockElement::SetPropertyValuesEx(
                                    (int)$saved['ELEMENT_ID'],
                                    $iblockId,
                                    [
                                            $this->arParams['PROP_FILE']      => $fileArr,
                                            $this->arParams['PROP_FILE_NAME'] => $fileName,
                                    ]
                            );

                            $this->outputBinaryDownload($body, $fileName, 'application/pdf');
                            return;
                        }
                        // если не удалось — ниже упадём в фолбэк HH
                    }
                }

                // 3) фолбэк: отдаём напрямую из HH
                $this->streamHhFile($api['access_token'], $downloadPdfUrl, $fileName, 'application/pdf');
                return;
            }
        }

        $withContactUrl = $data['actions']['get_with_contact']['url'] ?? null;
        $this->arResult['WITH_CONTACT_URL'] = $withContactUrl;

        // сохранили статус из первого ответа (обычного resumes/{id})
        $baseJobSearchStatus = $data['job_search_status'] ?? null;

        // 2) если попросили контакты — подгружаем с contact-url
        if ($showContacts && $withContactUrl) {
            try {
                $dataWith = $this->fetchByUrl($api['access_token'], (string)$withContactUrl);

                if (!isset($dataWith['errors'])) {

                    // ✅ если во втором ответе нет job_search_status — вернём из первого
                    if (empty($dataWith['job_search_status']) && !empty($baseJobSearchStatus)) {
                        $dataWith['job_search_status'] = $baseJobSearchStatus;
                    }

                    $data = $dataWith;
                } else {
                    // оставляем без контактов
                }
            } catch (\Throwable $e) {
                // оставляем без контактов
            }
        }


        $this->arResult['DATA'] = $data;

        // ссылка "Показать контакты"
        $basePath = strtok($_SERVER['REQUEST_URI'], '?');
        $this->arResult['SHOW_CONTACTS_URL'] = $basePath . '?' . http_build_query([
                'id'       => $resumeId,
                'cardId'   => $cardId,
                'show'     => 'Y',
            ]);

        // ссылка на скачивание
        $this->arResult['DOWNLOAD_PDF_URL'] = $basePath . '?' . http_build_query([
                        'id'      => $resumeId,
                        'cardId'  => $cardId,
                        'download'=> 'pdf',
                        'sessid'  => bitrix_sessid(),
                ]);

        // Проверка: есть ли резюме в инфоблоке + дата обновления
        $this->fillIblockExisting($iblockId, (string)($data['id'] ?? ''));

        # Если резюме нет в ИБ, то ищем в архиве по имени
        if(empty($this->arResult['EXISTING_IBLOCK_ELEMENT_ID'])) {
            $firstName = $data['first_name'] ?? '';
            $lastName = $data['last_name'] ?? '';

            $arArchive = self::searchArchiveByName2($firstName, $lastName);
            $this->arResult['SEARCH_ARCHIVE'] = $arArchive;
        }
        // Список открытых заявок + карта уже прикреплённых
        $this->fillOpenVacanciesAndAttachments($api, (string)($data['id'] ?? ''), $cardId);

        // POST: add_to_block
        if ($this->_request->isPost() && (string)$this->_request->getPost('add_to_block') === '1') {
            $this->handleAddToBlock($api, $iblockId, $withContactUrl);
        }

        // HTML резюме (для отображения и для сохранения в инфоблок)
        $this->arResult['RESUME_HTML'] = $this->generateResumeHtml($this->arResult['DATA'],false);

        $this->includeComponentTemplate();
    }

    private function httpClient(string $accessToken): HttpClient
    {
        $http = new HttpClient();
        $http->setHeader('Authorization', 'Bearer ' . $accessToken);
        $http->setHeader('User-Agent', 'HfsBitrixEmployerIntegration/1.0');
        return $http;
    }

    private function fetchResume(string $accessToken, string $resumeId): array
    {
        $http = $this->httpClient($accessToken);
        $url = 'https://api.hh.kz/resumes/' . $resumeId . '?' . http_build_query([
                'with_job_search_status' => true,
            ]);
        $response = $http->get($url);
        $data = json_decode((string)$response, true);
        return is_array($data) ? $data : ['errors' => [['value' => 'Bad JSON']]];
    }

    private function fetchByUrl(string $accessToken, string $url): array
    {
        $http = $this->httpClient($accessToken);
        $response = $http->get($url);
        $data = json_decode((string)$response, true);
        return is_array($data) ? $data : ['errors' => [['value' => 'Bad JSON']]];
    }

    private function fillIblockExisting(int $iblockId, string $hhId): void
    {
        if ($iblockId <= 0 || $hhId === '') return;

        $existingId = 0;
        $modifiedDate = null;

        $rsEl = CIBlockElement::GetList(
            [],
            [
                'IBLOCK_ID' => $iblockId,
                'ACTIVE' => 'Y',
                'PROPERTY_' . $this->arParams['PROP_HH_CANDIDATE_ID'] => $hhId,
            ],
            false,
            ['nTopCount' => 1],
            ['ID', 'TIMESTAMP_X', 'PROPERTY_VACANCY_CANDIDATE_CARD']
        );

        if ($row = $rsEl->Fetch()) {
            $existingId = (int)$row['ID'];
            $modifiedDate = (string)($row['TIMESTAMP_X'] ?? null);
            $existingCardId = (int)$row['PROPERTY_VACANCY_CANDIDATE_CARD_VALUE'];
        }

        $this->arResult['EXISTING_IBLOCK_ELEMENT_ID'] = $existingId;
        $this->arResult['MODIFIED_DATE'] = $modifiedDate;
        if(!empty($existingCardId)) {
            $this->arResult['EXISTING_VACANCY_CANDIDATE_CARD'] = $existingCardId;
            $container = Container::getInstance();
            $factory = $container->getFactory(1062);
            $existingCard = $factory->getItem($existingCardId);
            $this->arResult['EXISTING_VACANCY_CANDIDATE_CARD_TITLE'] = $existingCard->getTitle();
        }
    }

    private function fillOpenVacanciesAndAttachments(array $api, string $hhId, int $cardId): void
    {
        $candidateTypeId   = (int)($api['crm_hfs_hr_candidate_database'] ?? 0);
        $recruitmentTypeId = (int)($api['crm_hfs_hr_recruitment'] ?? 0);

        if ($candidateTypeId <= 0 || $recruitmentTypeId <= 0) {
            $this->arResult['OPEN_VACANCIES'] = [];
            $this->arResult['OPEN_VACANCIES_JS'] = [];
            return;
        }

        $container = Container::getInstance();
        $recruitmentFactory = $container->getFactory($recruitmentTypeId);
        if (!$recruitmentFactory) return;

        // Открытые заявки
        $elements = $recruitmentFactory->getItems([
            'filter' => ['=STAGE_ID' => $this->arParams['OPEN_STAGE_ID']],
            'order'  => ['CREATED_TIME' => 'ASC'],
        ]);

        $openVacancies = [];
        foreach ($elements as $element) {
            $openVacancies[] = [
                'ID' => (int)$element->getId(),
                'TITLE' => (string)$element->getTitle(),
            ];
        }

        $this->arResult['OPEN_VACANCIES'] = $openVacancies;

        // Карта: vacancyId => candidateId (уже прикреплен)
        $attachedMap = [];
        if ($hhId !== '') {
            $candidateFactory = $container->getFactory($candidateTypeId);
            if ($candidateFactory) {
                $parentFieldName = 'PARENT_ID_' . $recruitmentTypeId;
                $openVacIds = array_map('intval', array_column($openVacancies, 'ID'));
                $openVacSet = array_flip($openVacIds);

                $itemsByHh = $candidateFactory->getItems([
                    'filter' => ['=' . $this->arParams['UF_HH_ID'] => $hhId],
                    'select' => ['ID', $parentFieldName],
                ]);

                foreach ($itemsByHh as $it) {
                    $candId = (int)$it->getId();
                    $parentVal = $it->get($parentFieldName);
                    $vals = is_array($parentVal) ? $parentVal : [$parentVal];

                    foreach ($vals as $val) {
                        $vacId = $this->parseVacancyIdFromParent($val);
                        if ($vacId > 0 && isset($openVacSet[$vacId])) {
                            $attachedMap[$vacId] = $attachedMap[$vacId] ?? $candId;
                        }
                    }
                }
            }
        }

        // JS-структура
        $openVacanciesJs = [];
        foreach ($openVacancies as $v) {
            $vid = (int)$v['ID'];
            $cid = (int)($attachedMap[$vid] ?? 0);

            $openVacanciesJs[] = [
                'id'          => $vid,
                'title'       => (string)$v['TITLE'],
                'attached'    => $cid > 0,
                'candidateId' => $cid,
            ];
        }

        $this->arResult['OPEN_VACANCIES_JS'] = $openVacanciesJs;

        // выбранные по умолчанию
        $this->arResult['SELECTED_VACANCY_IDS'] = $cardId ? [(int)$cardId] : [];
    }

    private function parseVacancyIdFromParent($val): int
    {
        if (is_numeric($val)) return (int)$val;

        if (is_string($val) && preg_match('/(\d+)$/', $val, $m)) {
            return (int)$m[1];
        }
        return 0;
    }

    private function handleAddToBlock(array $api, int $iblockId, ?string $withContactUrlFromGet): void
    {
        global $USER;

        $accessToken = (string)($api['access_token'] ?? '');
        if ($accessToken === '') {
            $this->arResult['ADD_RESULT']['errors'][] = 'Нет access_token';
            return;
        }

        $candidateTypeId   = (int)($api['crm_hfs_hr_candidate_database'] ?? 0);
        $recruitmentTypeId = (int)($api['crm_hfs_hr_recruitment'] ?? 0);

        if ($candidateTypeId <= 0 || $recruitmentTypeId <= 0) {
            $this->arResult['ADD_RESULT']['errors'][] = 'Нет настроек ENTITY_TYPE_ID (candidate/recruitment)';
            return;
        }

        $container = Container::getInstance();
        $candidateFactory = $container->getFactory($candidateTypeId);
        $recruitmentFactory = $container->getFactory($recruitmentTypeId);

        if (!$candidateFactory) {
            $this->arResult['ADD_RESULT']['errors'][] = 'Factory кандидатов не найден';
            return;
        }
        if (!$recruitmentFactory) {
            $this->arResult['ADD_RESULT']['errors'][] = 'Factory заявок не найден';
            return;
        }

        // vacancy_ids (JSON/CSV/array)
        $cardId = (int)($this->_request->getPost('cardId') ?? 0);
        $vacancyIdsRaw = $this->_request->getPost('vacancy_ids');

        $vacancyIds = [];
        if (is_array($vacancyIdsRaw)) {
            $vacancyIds = array_map('intval', $vacancyIdsRaw);
        } elseif (is_string($vacancyIdsRaw) && $vacancyIdsRaw !== '') {
            try {
                $tmp = Json::decode($vacancyIdsRaw);
                if (is_array($tmp)) {
                    $vacancyIds = array_map('intval', $tmp);
                }
            } catch (\Throwable $e) {
                $vacancyIds = array_map('intval', array_filter(explode(',', $vacancyIdsRaw)));
            }
        }

        $vacancyIds = array_values(array_unique(array_filter($vacancyIds)));

        if (empty($vacancyIds) && $cardId > 0) {
            $vacancyIds = [$cardId];
        }

        if (empty($vacancyIds)) {
            $this->arResult['ADD_RESULT']['errors'][] = 'Не выбраны заявки';
            return;
        }

        // резюме: берем либо with_contact_url из POST, либо обычный resumes/{id}
        $resumeIdPost = (string)($this->_request->getPost('resume_id') ?? '');
        $resumeIdPost = trim($resumeIdPost);
        if ($resumeIdPost === '') {
            $this->arResult['ADD_RESULT']['errors'][] = 'Не передан resume_id';
            return;
        }

        $withContactUrlPost = (string)($this->_request->getPost('with_contact_url') ?? '');
        $withContactUrl = $withContactUrlPost !== '' ? $withContactUrlPost : (string)$withContactUrlFromGet;

        try {
            $data = $withContactUrl ? $this->fetchByUrl($accessToken, $withContactUrl) : $this->fetchResume($accessToken, $resumeIdPost);
        } catch (\Throwable $e) {
            $this->arResult['ADD_RESULT']['errors'][] = 'Ошибка получения резюме: ' . $e->getMessage();
            return;
        }

        if (isset($data['errors'])) {
            $this->arResult['ADD_RESULT']['errors'][] = 'Ошибка получения резюме (HH API)';
            return;
        }

        $hhId = (string)($data['id'] ?? '');
        if ($hhId === '') {
            $this->arResult['ADD_RESULT']['errors'][] = 'Не удалось получить HH ID';
            return;
        }

        $photoUrl = (string)($data['photo']['medium'] ?? $data['photo']['small'] ?? '');
        $detailPicture = $this->makeDetailPictureFromUrl($photoUrl); // может быть null

        // контакты
        $contacts = [];
        if (!empty($data['contact']) && is_array($data['contact'])) {
            foreach ($data['contact'] as $contact) {
                if (isset($contact['value']['formatted'])) {
                    $contacts[] = (string)$contact['value']['formatted'];
                } elseif (isset($contact['value'])) {
                    $contacts[] = (string)$contact['value'];
                } else {
                    $contacts[] = 'Скрыто';
                }
            }
        } else {
            $contacts[] = 'Контакты скрыты';
        }

        $fio = !empty($data['first_name'])
            ? trim((string)($data['first_name'] ?? '') . ' ' . (string)($data['last_name'] ?? ''))
            : 'ФИО скрыто';

        $lastName = !empty($data['last_name']) ? $data['last_name'] : '';

        $firstName = !empty($data['first_name']) ? $data['first_name'] : '';

        $middleName = !empty($data['middle_name']) ? $data['middle_name'] : '';

        $salaryProp = !empty($data['salary'])
            ? ((string)($data['salary']['amount'] ?? '') . '|' . (string)($data['salary']['currency'] ?? ''))
            : '';

        // телефон
        $phone = '';
        if (!empty($data['contact']) && is_array($data['contact'])) {
            foreach ($data['contact'] as $contact) {
                if ($contact['kind'] == 'phone') {
                    $phone = $contact['contact_value'];
                }
            }
        }
        // email
        $email = '';
        if (!empty($data['contact']) && is_array($data['contact'])) {
            foreach ($data['contact'] as $contact) {
                if ($contact['kind'] == 'email') {
                    $email = $contact['contact_value'];
                }
            }
        }

        // последняя работа
        $lastJobCompany = '';
        if (!empty($data['experience']) && is_array($data['experience'])) {
            $lastJobCompany = $data['experience'][0]['company'];
        }
        // последняя должность
        $lastJobPosition = '';
        if (!empty($data['experience']) && is_array($data['experience'])) {
            $lastJobPosition = $data['experience'][0]['position'];
        }

        $date_of_birth = $data['birth_date'] ?? '';


        $hhUrl = (string)($data['alternate_url'] ?? '');

        // HTML
        $html = $this->generateResumeHtml($data, true);

        // --- PDF для сохранения в ИБ (сразу один раз) ---
        $pdfUrl = (string)($data['download']['pdf']['url'] ?? '');
        $pdfFileName = $pdfUrl ? $this->buildResumeFilename($data, 'pdf') : '';
        $pdfFileArr = null;

        if ($pdfUrl !== '') {
            $err = '';
            $body = $this->fetchBinary($accessToken, $pdfUrl, $err);
            if ($body !== null) {
                $pdfFileArr = $this->makeFileArrayFromBody($body, $pdfFileName, 'application/pdf');
            } else {
                // не критично, просто покажем предупреждение в errors
                $errors[] = 'Не удалось скачать PDF резюме для ИБ: ' . $err;
            }
        }

        // существующий элемент инфоблока по HH_CANDIDATE_ID
        $existingIblockElementId = 0;
        if ($iblockId > 0) {
            $rsEl = CIBlockElement::GetList(
                [],
                [
                    'IBLOCK_ID' => $iblockId,
                    'ACTIVE' => 'Y',
                    'PROPERTY_' . $this->arParams['PROP_HH_CANDIDATE_ID'] => $hhId,
                ],
                false,
                ['nTopCount' => 1],
                ['ID']
            );
            if ($row = $rsEl->Fetch()) {
                $existingIblockElementId = (int)$row['ID'];
            }
        }

        $parentFieldName = 'PARENT_ID_' . $recruitmentTypeId;

        $created = [];
        $skipped = [];
        $errors  = [];

        $newCandidateIdsForIblock = [];

        foreach ($vacancyIds as $vacancyId) {
            $vacancyId = (int)$vacancyId;
            if ($vacancyId <= 0) continue;

            // проверка дубля
            $existing = $candidateFactory->getItems([
                'filter' => [
                    '=' . $this->arParams['UF_HH_ID'] => $hhId,
                    '=' . $parentFieldName => $vacancyId,
                ],
                'select' => ['ID', 'TITLE', $this->arParams['UF_HH_ID'], $parentFieldName],
                'limit'  => 1,
            ]);

            if (!empty($existing)) {
                $item = reset($existing);
                $skipped[] = 'Заявка #' . $vacancyId . ' — уже есть кандидат (ID: ' . (int)$item->getId() . ')';
                continue;
            }

            // заявка: наблюдатели + title
            $ri = $recruitmentFactory->getItem($vacancyId);
            $observers = [(int)$USER->GetID()];
            $vacancyTitle = '';

            if ($ri) {
                $rd = $ri->getData();
                $vacancyTitle = (string)($rd['TITLE'] ?? '');
                if (!empty($rd['OBSERVERS'])) {
                    $observers = array_merge($observers, (array)$rd['OBSERVERS']);
                }
            }
            $observers = array_values(array_unique(array_filter(array_map('intval', $observers))));

            $itemData = [
                'TITLE' => (string)($data['title'] ?? 'Резюме') . ': ' . $fio . ($vacancyTitle ? ' ('.$vacancyTitle.')' : ''),
                $this->arParams['UF_CONTACTS'] => $contacts,
                $this->arParams['UF_LINK_HH']  => $hhUrl,
                $this->arParams['UF_HH_ID']    => $hhId,
                $parentFieldName               => $vacancyId,
            ];

            $item = $candidateFactory->createItem($itemData);
            $item->setAssignedById((int)$USER->GetID());
            $item->setObservers($observers);

            $op = $candidateFactory->getAddOperation($item);
            $op->disableCheckAccess();
            $op->disableCheckFields();

            $res = $op->launch();
            if (!$res->isSuccess()) {
                $errors[] = 'Заявка #' . $vacancyId . ' — ошибка CRM: ' . implode(', ', $res->getErrorMessages());
                continue;
            }

            $candidateId = (int)$res->getId();
            $newCandidateIdsForIblock[] = $candidateId;
            $created[] = 'Заявка #' . $vacancyId . ' — создан кандидат ID: ' . $candidateId;

            // если инфоблока нет — создаем один раз
            if ($existingIblockElementId <= 0 && $iblockId > 0) {
                $el = new CIBlockElement();

                $props = [
                    $this->arParams['PROP_CANDIDATE_CARD'] => [$candidateId],
                    $this->arParams['PROP_JSON']           => Json::encode($data, JSON_UNESCAPED_UNICODE),
                    $this->arParams['PROP_SALARY']         => $salaryProp,
                    $this->arParams['PROP_HH_CANDIDATE_ID']=> $hhId,
                    $this->arParams['PROP_LAST_NAME']=> $lastName,
                    $this->arParams['PROP_FIRST_NAME']=> $firstName,
                    $this->arParams['PROP_MIDDLE_NAME']=> $middleName,
                    $this->arParams['PROP_PHONE']=> $phone,
                    $this->arParams['PROP_EMAIL']=> $email,
                    $this->arParams['PROP_LAST_JOB_POSITION']=> $lastJobCompany,
                    $this->arParams['PROP_LAST_JOB_COMPANY']=> $lastJobPosition,
                    $this->arParams['PROP_DATE_OF_BIRTH']=> $date_of_birth,
                ];

                if ($pdfFileArr) {
                    $props[$this->arParams['PROP_FILE']] = $pdfFileArr;
                    $props[$this->arParams['PROP_FILE_NAME']] = $pdfFileName;
                }

                $arLoad = [
                    'MODIFIED_BY'      => (int)$USER->GetID(),
                    'IBLOCK_ID'        => $iblockId,
                    'NAME'             => $fio,
                    'DETAIL_TEXT'      => $html,
                    'DETAIL_TEXT_TYPE' => 'html',
                    'ACTIVE'           => 'Y',
                    'PROPERTY_VALUES'  => $props,
                ];

                if ($detailPicture) {
                    $arLoad['DETAIL_PICTURE'] = $detailPicture;
                }

                $newId = (int)$el->Add($arLoad);
                if ($newId > 0) {
                    $existingIblockElementId = $newId;
                } else {
                    $errors[] = 'Ошибка добавления в инфоблок: ' . (string)$el->LAST_ERROR;
                }
            }
        }

        // обновление существующего инфоблока: добавляем candidate ids в множественное свойство
        if ($existingIblockElementId > 0 && $iblockId > 0 && !empty($newCandidateIdsForIblock)) {
            $current = [];
            $rsProp = CIBlockElement::GetProperty(
                $iblockId,
                $existingIblockElementId,
                ['sort' => 'asc', 'id' => 'asc'],
                ['CODE' => $this->arParams['PROP_CANDIDATE_CARD']]
            );

            while ($p = $rsProp->Fetch()) {
                if (!empty($p['VALUE'])) $current[] = (int)$p['VALUE'];
            }

            $merged = array_values(array_unique(array_merge($current, array_map('intval', $newCandidateIdsForIblock))));

            $propsUpdate = [
                    $this->arParams['PROP_JSON']            => Json::encode($data, JSON_UNESCAPED_UNICODE),
                    $this->arParams['PROP_SALARY']          => $salaryProp,
                    $this->arParams['PROP_HH_CANDIDATE_ID'] => $hhId,
                    $this->arParams['PROP_LAST_NAME']       => $lastName,
                    $this->arParams['PROP_FIRST_NAME']      => $firstName,
                    $this->arParams['PROP_MIDDLE_NAME']     => $middleName,
                    $this->arParams['PROP_PHONE']           => $phone,
                    $this->arParams['PROP_EMAIL']           => $email,
                    $this->arParams['PROP_LAST_JOB_POSITION'] => $lastJobCompany,
                    $this->arParams['PROP_LAST_JOB_COMPANY']  => $lastJobPosition,
                    $this->arParams['PROP_DATE_OF_BIRTH']   => $date_of_birth,
            ];

            if (!empty($merged)) {
                $propsUpdate[$this->arParams['PROP_CANDIDATE_CARD']] = $merged;
            }

            // файл резюме
            if ($pdfFileArr) {
                $propsUpdate[$this->arParams['PROP_FILE']] = $pdfFileArr;
                $propsUpdate[$this->arParams['PROP_FILE_NAME']] = $pdfFileName;
            }

            CIBlockElement::SetPropertyValuesEx($existingIblockElementId, $iblockId, $propsUpdate);

            $updateFields = [
                    'MODIFIED_BY'      => (int)$USER->GetID(),
                    'NAME'             => $fio,
                    'DETAIL_TEXT'      => $html,
                    'DETAIL_TEXT_TYPE' => 'html',
            ];

            if ($detailPicture) {
                $updateFields['DETAIL_PICTURE'] = $detailPicture;
            }

            // если надо удалять картинку, когда фото нет:
            // else { $updateFields['DETAIL_PICTURE'] = ['del' => 'Y']; }

            $el = new CIBlockElement();
            $el->Update($existingIblockElementId, $updateFields);

        }

        $this->arResult['ADD_RESULT'] = [
            'created' => $created,
            'skipped' => $skipped,
            'errors'  => $errors,
        ];

        // обновим арResult "есть в базе"
        $this->fillIblockExisting($iblockId, $hhId);
    }

    private function formatMonthYearRu(?string $date): string
    {
        if (empty($date)) return '';
        $ts = strtotime($date);
        if (!$ts) return '';

        $months = [
            1 => 'янв', 2 => 'фев', 3 => 'мар', 4 => 'апр', 5 => 'май', 6 => 'июн',
            7 => 'июл', 8 => 'авг', 9 => 'сен', 10 => 'окт', 11 => 'ноя', 12 => 'дек',
        ];

        $m = (int)date('n', $ts);
        $y = date('Y', $ts);

        return ($months[$m] ?? '') . ' ' . $y;
    }

    private function hhStatusClass(?string $statusId): string
    {
        return match ((string)$statusId) {
            'active_search'        => 'hh-status--green',
            'looking_for_offers'   => 'hh-status--blue',
            'not_looking_for_job'  => 'hh-status--gray',
            'has_job_offer'        => 'hh-status--amber',
            'accepted_job_offer'   => 'hh-status--purple',
            default                => 'hh-status--gray',
        };
    }

    private function buildSalaryText(array $data): string
    {
        if (!empty($data['salary']['amount'])) {
            $amount = number_format((float)$data['salary']['amount'], 0, '.', ' ');
            $cur = (string)($data['salary']['currency'] ?? '');
            return $amount . ' ' . $cur;
        }
        return 'по договорённости';
    }

    private function makeDetailPictureFromUrl(?string $url): ?array
    {
        $url = trim((string)$url);
        if ($url === '') return null;

        //Bitrix сам скачает по URL (если разрешено в окружении)
        $f = \CFile::MakeFileArray($url);
        if (is_array($f) && !empty($f['tmp_name']) && file_exists($f['tmp_name'])) {
            return $f;
        }

        return null;
    }

    private function generateResumeHtml(array $data, bool $forIblock = false): string
    {
        $salaryText = $this->buildSalaryText($data);

        ob_start();
        ?>
        <div class="hh-header">
            <?php
            $hhPhotoUrl = (string)($data['photo']['medium'] ?? $data['photo']['small'] ?? '');
            $hasPhoto = $hhPhotoUrl !== '';

            if ($forIblock) {
                // для сохранения в инфоблок — оставляем плейсхолдер
                $photoBlock = $hasPhoto
                        ? "<div class=\"hh-photo\" style=\"background-image:url('#HFS_DETAIL_PICTURE_SRC#')\"></div>"
                        : '<div class="hh-photo"><svg ...></svg></div>';
            } else {
                // для показа на странице — реальный URL из HH
                $photoBlock = $hasPhoto
                        ? "<div class=\"hh-photo\" style=\"background-image:url('".htmlspecialcharsbx($hhPhotoUrl)."')\"></div>"
                        : '<div class="hh-photo"><svg ...></svg></div>';
            }
            ?>
            <?=$photoBlock?>
            <div class="hh-header-info">
                <h2><?=htmlspecialcharsbx(trim((string)($data['first_name'] ?? '').' '.(string)($data['last_name'] ?? '')))?></h2>
                <p><?=htmlspecialcharsbx((string)($data['gender']['name'] ?? ''))?>, <?=htmlspecialcharsbx((string)($data['age'] ?? ''))?> лет</p>
                <p><?=htmlspecialcharsbx((string)($data['area']['name'] ?? ''))?></p>

                <?php
                $hhStatusId   = (string)($data['job_search_status']['id'] ?? '');
                $hhStatusName = (string)($data['job_search_status']['name'] ?? '—');
                $hhStatusCss  = $this->hhStatusClass($hhStatusId);
                ?>
                <div class="hh-status <?=htmlspecialcharsbx($hhStatusCss)?>">
                    <?=htmlspecialcharsbx($hhStatusName)?>
                </div>

                <?php if (!empty($data['updated_at'])): ?>
                    <p style="font-size:13px;color:#888;margin-top:4px;">
                        Дата обновления в hh <?=date('d.m.Y', strtotime((string)$data['updated_at']))?>
                    </p>
                <?php endif; ?>

                <p class="hfs-salary">Зарплата: <?=htmlspecialcharsbx($salaryText)?></p>
            </div>
        </div>

        <div class="resume-section">
            <h3>Контакты</h3>

            <div class="hh-contact-row">
                <?php
                $contacts = $data['contact'] ?? [];

                $phone = null;
                $email = null;
                $links = [];

                foreach ((array)$contacts as $c) {
                    $typeId   = $c['type']['id']   ?? '';
                    $typeName = $c['type']['name'] ?? '';
                    $kind     = $c['kind']         ?? '';

                    if (($kind === 'phone' || $typeId === 'cell') && !$phone) {
                        $phone = $c; continue;
                    }
                    if (($kind === 'email' || $typeId === 'email') && !$email) {
                        $email = $c; continue;
                    }

                    $url = $c['links']['web'] ?? $c['value'] ?? $c['contact_value'] ?? '';
                    if ($url) {
                        $label = $typeName ?: $url;
                        $nameLower = mb_strtolower((string)$typeName);

                        $icon = '<svg class="hh-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="11" fill="#e5e7eb" stroke="#9ca3af" stroke-width="1"/>
                            <path d="M12 1.5a15 15 0 0 0 0 21M12 1.5a15 15 0 0 1 0 21" stroke="#9ca3af" stroke-width="1" fill="none"/>
                            <path d="M3 12h18M4.5 7h15M4.5 17h15" stroke="#9ca3af" stroke-width="1" fill="none"/>
                        </svg>';

                        if (strpos($nameLower, 'whatsapp') !== false) {
                            $icon = '<svg class="hh-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="12" cy="12" r="11" fill="#22c55e"/>
                                <path d="M9.2 7.5c.2-.4.3-.6.7-.6h.6c.2 0 .5.1.6.4l.6 1.4c.1.3 0 .6-.1.8l-.4.5c-.1.1-.1.3 0 .4a6 6 0 0 0 2.9 2.9c.1.1.3.1.4 0l.5-.4c.2-.1.5-.2.8-.1l1.4.6c.3.1.4.4.4.6v.6c0 .4-.2.6-.6.7-1 .3-1.9.4-2.9.2-1.4-.2-2.8-.9-4-1.9s-2-2.5-2.3-4c-.2-1 .0-2 .3-3Z" fill="white"/>
                            </svg>';
                        } elseif (strpos($nameLower, 'telegram') !== false) {
                            $icon = '<svg class="hh-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="12" cy="12" r="11" fill="#0ea5e9"/>
                                <path d="M8 11.9 15.8 8c.3-.1.6.1.5.4l-1.5 7c-.1.4-.6.5-.9.2l-2-2-1.4 1.4c-.2.2-.6.1-.7-.1l-.9-2.4c-.1-.3 0-.6.3-.7Z" fill="white"/>
                            </svg>';
                        } elseif (strpos($nameLower, 'github') !== false) {
                            $icon = '<svg class="hh-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                                <circle cx="12" cy="12" r="11" fill="#111827"/>
                                <path d="M12 6.5c-3 0-5.2 2.2-5.2 5.1 0 2.3 1.4 4.2 3.3 4.9-.1-.3-.1-.7 0-1l.3-1.3c-1 0-1.7-.7-1.9-1.5l-.1-.3c-.1-.3-.3-.5-.5-.7l.6-.1c.3 0 .5.2.6.4l.1.3c.2.5.7.8 1.2.8.4 0 .7-.1.9-.2.1-.5.4-.9.8-1.2-1.1-.1-1.8-.7-1.8-1.8 0-.5.2-.9.5-1.3-.2-.6 0-1.1.1-1.3.6 0 1.1.3 1.5.6.4-.2.9-.3 1.4-.3s1 .1 1.4.3c.4-.4.9-.6 1.5-.6.1.2.3.7.1 1.3.3.3.5.8.5 1.3 0 1.1-.7 1.7-1.8 1.8.5.4.8 1 .8 1.7v1.3c0 .1-.1.2-.2.3-2.6.8-5.6-.4-6.3-3.1" fill="#f9fafb"/>
                            </svg>';
                        }

                        $links[] = ['url' => (string)$url, 'label' => (string)$label, 'icon' => $icon];
                    }
                }

                $itemsPrinted = 0;

                if ($phone) {
                    $formatted = $phone['value']['formatted'] ?? $phone['contact_value'] ?? '';
                    $telHref = preg_replace('/\D+/', '', (string)$formatted);
                    $preferred = !empty($phone['preferred']);
                    ?>
                    <div class="hh-contact-item">
                        <a href="tel:<?=htmlspecialcharsbx($telHref)?>" class="hh-contact-phone"><?=htmlspecialcharsbx((string)$formatted)?></a>
                        <?php if ($preferred): ?>
                            <span class="hh-contact-meta">Предпочтительная связь</span>
                        <?php endif; ?>
                    </div>
                    <?php
                    $itemsPrinted++;
                }

                if ($email) {
                    if ($itemsPrinted > 0) echo '<span class="hh-contact-sep">&middot;</span>';
                    $emailValue = $email['value'] ?? $email['contact_value'] ?? '';
                    ?>
                    <div class="hh-contact-item">
                        <span class="hh-contact-email-icon">✉</span>
                        <a href="mailto:<?=htmlspecialcharsbx((string)$emailValue)?>" class="hh-contact-email"><?=htmlspecialcharsbx((string)$emailValue)?></a>
                    </div>
                    <?php
                    $itemsPrinted++;
                }

                foreach ($links as $link) {
                    if ($itemsPrinted > 0) echo '<span class="hh-contact-sep">&middot;</span>';
                    ?>
                    <a href="<?=htmlspecialcharsbx($link['url'])?>" class="hh-contact-link" target="_blank" rel="noopener noreferrer">
                        <span class="hh-contact-link-icon"><?=$link['icon']?></span>
                        <span><?=htmlspecialcharsbx($link['label'])?></span>
                    </a>
                    <?php
                    $itemsPrinted++;
                }

                if ($itemsPrinted === 0) {
                    echo '<span class="hh-contact-meta">Контакты скрыты</span>';
                }
                ?>
            </div>
        </div>

        <div class="resume-section">
            <h3 class="hh-title"><?=htmlspecialcharsbx((string)($data['title'] ?? ''))?></h3>
            <div>
                <?php
                if (!empty($data['professional_roles'])) {
                    foreach ($data['professional_roles'] as $pr) {
                        echo '<div>Специализации: ' . htmlspecialcharsbx((string)($pr['name'] ?? '')) . '</div>';
                    }
                }
                ?>
            </div>
        </div>

        <div class="resume-section">
            <?php
            $totalMonths = (int)($data['total_experience']['months'] ?? 0);
            $experienceText = 'Нет опыта';

            if ($totalMonths > 0) {
                $years = floor($totalMonths / 12);
                $months = $totalMonths % 12;

                $y = (int)$years;
                $m = (int)$months;

                $yearWord = ($y == 1) ? 'год' : (($y < 5) ? 'года' : 'лет');
                $monthWord = ($m == 1) ? 'месяц' : (($m < 5) ? 'месяца' : 'месяцев');

                if ($y > 0 && $m > 0) $experienceText = "{$y} {$yearWord} {$m} {$monthWord}";
                elseif ($y > 0)       $experienceText = "{$y} {$yearWord}";
                else                  $experienceText = "{$m} {$monthWord}";
            }
            ?>
            <h3>Опыт работы: <?=$experienceText?></h3>

            <?php if (!empty($data['experience'])): ?>
                <ul style="list-style:none; padding:0; margin:0;">
                    <?php foreach ($data['experience'] as $exp): ?>
                        <li style="margin-bottom:20px;">
                            <b><?=htmlspecialcharsbx((string)($exp['position'] ?? '—'))?></b>
                            — <?=htmlspecialcharsbx((string)($exp['company'] ?? '—'))?><br>

                            <small>
                                <?=htmlspecialcharsbx($this->formatMonthYearRu((string)($exp['start'] ?? '')))?>
                                –
                                <?=!empty($exp['end']) ? htmlspecialcharsbx($this->formatMonthYearRu((string)$exp['end'])) : 'по настоящее время'?>
                            </small>

                            <?php if (!empty($exp['area']['name'])): ?>
                                , <?=htmlspecialcharsbx((string)$exp['area']['name'])?>
                            <?php endif; ?>

                            <?php if (!empty($exp['description'])): ?>
                                <div style="margin-top:5px; white-space:pre-line; color:#555;">
                                    <?=nl2br(htmlspecialcharsbx(trim((string)$exp['description'])))?>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>Нет данных</p>
            <?php endif; ?>
        </div>

        <div class="resume-section">
            <h3>Образование</h3>
            <?php $education = $data['education'] ?? []; ?>

            <?php if (!empty($education['level']['name'])): ?>
                <p><b>Уровень:</b> <?=htmlspecialcharsbx((string)$education['level']['name'])?></p>
            <?php endif; ?>

            <?php if (!empty($education['primary'])): ?>
                <ul style="list-style:none; padding:0; margin:0;">
                    <?php foreach ($education['primary'] as $edu): ?>
                        <li style="margin-bottom:10px;">
                            <b><?=htmlspecialcharsbx((string)($edu['name'] ?? '—'))?></b>
                            <?php if (!empty($edu['organization'])): ?>
                                — <?=htmlspecialcharsbx((string)$edu['organization'])?>
                            <?php endif; ?>

                            <?php if (!empty($edu['result'])): ?>
                                <br><small>Специальность: <?=htmlspecialcharsbx((string)$edu['result'])?></small>
                            <?php endif; ?>

                            <?php if (!empty($edu['year'])): ?>
                                <br><small>Год окончания: <?=htmlspecialcharsbx((string)$edu['year'])?></small>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>Нет данных об основном образовании</p>
            <?php endif; ?>

            <?php if (!empty($education['additional'])): ?>
                <h4 style="margin-top:15px;">Дополнительное образование</h4>
                <ul style="list-style:none; padding:0; margin:0;">
                    <?php foreach ($education['additional'] as $add): ?>
                        <li style="margin-bottom:10px;">
                            <b><?=htmlspecialcharsbx((string)($add['name'] ?? '—'))?></b>
                            <?php if (!empty($add['organization'])): ?>
                                — <?=htmlspecialcharsbx((string)$add['organization'])?>
                            <?php endif; ?>

                            <?php if (!empty($add['result'])): ?>
                                <br><small>Результат: <?=htmlspecialcharsbx((string)$add['result'])?></small>
                            <?php endif; ?>

                            <?php if (!empty($add['year'])): ?>
                                <br><small>Год: <?=htmlspecialcharsbx((string)$add['year'])?></small>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="resume-section">
            <h3>Навыки</h3>
            <?php if (!empty($data['skill_set'])): ?>
                <ul>
                    <?php foreach ((array)$data['skill_set'] as $skill): ?>
                        <li><?=htmlspecialcharsbx((string)$skill)?></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>Нет данных</p>
            <?php endif; ?>
        </div>

        <div class="resume-section">
            <h3>Языки</h3>
            <?php if (!empty($data['language'])): ?>
                <ul>
                    <?php foreach ((array)$data['language'] as $lang): ?>
                        <li><?=htmlspecialcharsbx((string)($lang['name'] ?? ''))?> — <?=htmlspecialcharsbx((string)($lang['level']['name'] ?? ''))?></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p>Нет данных</p>
            <?php endif; ?>
        </div>

        <?php if (!empty($data['skills'])): ?>
        <div class="resume-section">
            <h3>Обо мне</h3>
            <p><?=htmlspecialcharsbx((string)$data['skills'])?></p>
        </div>
    <?php endif; ?>

        <?php
        return ob_get_clean();
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    private static function searchArchiveByName($firstName, $lastName): array
    {
        if(empty($firstName) || empty($lastName))
            return [];

        if(Loader::includeModule('iblock')){
            $filter = [
                    'NAME' => [
                            $lastName . ' ' . $firstName,
                            $firstName . ' ' . $lastName,
                    ],
            ];
            return \Bitrix\Iblock\ElementTable::getList([
                'filter' => $filter,
                'select' => ['ID', 'NAME'],
                'limit' => 5
            ])->fetchAll();
        }
        return [];
    }

    /**
     * @throws LoaderException
     */
    private function searchArchiveByName2($firstName, $lastName): array
    {
        if(empty($firstName) || empty($lastName))
            return [];

        // IBLOCK_ID
        $iblockId = (int)\Hfs\Utils\Helper\General::getIbIdByCode($this->arParams['IBLOCK_CODE']);
        if(empty($iblockId))
            return [];

        if(Loader::includeModule('iblock')){
            $rsEl = CIBlockElement::GetList(
                    ['NAME' => 'ASC'],
                    [
                            'IBLOCK_ID' => $iblockId,
                            'ACTIVE' => 'Y',
                            'NAME' => [
                                    $lastName . ' ' . $firstName,
                                    $firstName . ' ' . $lastName,
                            ],
                    ],
                    false,
                    ['nPageSize' => 5, 'iNumPage' => 1],
                    ['ID', 'NAME', 'PROPERTY_FILE', 'PROPERTY_VACANCY_CANDIDATE_CARD']
            );
            $arResult = [];
            while($row = $rsEl->GetNext()) {
                $arResult[] = $row;
            }

            return $arResult;
        }
        return [];
    }

    private function streamHhFile(string $accessToken, string $url, string $fileName, string $contentType): void
    {
        global $APPLICATION;

        $APPLICATION->RestartBuffer();
        while (ob_get_level()) { @ob_end_clean(); }

        $http = $this->httpClient($accessToken);
        $http->setRedirect(true);

        $body = $http->get($url);
        $status = (int)$http->getStatus();

        if ($body === false || $status >= 400) {
            http_response_code(502);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Ошибка скачивания из HH (status ' . $status . ')';
            die();
        }

        $safeName = $this->sanitizeFilename($fileName);
        $utfName  = rawurlencode($fileName);

        header('X-Content-Type-Options: nosniff');
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . strlen($body));
        header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . $utfName);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $body;
        die();
    }

    private function buildResumeFilename(array $data, string $ext): string
    {
        $fio = trim(
                (string)($data['last_name'] ?? '') . ' ' .
                (string)($data['first_name'] ?? '') . ' ' .
                (string)($data['middle_name'] ?? '')
        );

        $fio = trim(preg_replace('/\s+/u', ' ', $fio));
        if ($fio === '') {
            $fio = 'resume_' . (string)($data['id'] ?? 'unknown');
        }

        // оставим буквы/цифры/пробел/._-
        $fio = preg_replace('/[^\pL\pN\s\.\_\-]+/u', '', $fio);
        $fio = trim($fio);

        return ($fio ?: 'resume') . '.' . $ext;
    }

    private function sanitizeFilename(string $name): string
    {
        $name = str_replace(['"', "'", "\\", "\r", "\n"], '', $name);
        $name = trim($name);
        return $name !== '' ? $name : 'resume';
    }

    /**
     * Ищем в ИБ элемент по HH_ID и вытаскиваем FILE / FILE_NAME
     */
    private function findIblockResumeFile(int $iblockId, string $hhId): array
    {
        if ($iblockId <= 0 || $hhId === '') {
            return ['ELEMENT_ID' => 0, 'FILE_ID' => 0, 'FILE_NAME' => ''];
        }

        $rsEl = CIBlockElement::GetList(
                [],
                [
                        'IBLOCK_ID' => $iblockId,
                        'ACTIVE' => 'Y',
                        'PROPERTY_' . $this->arParams['PROP_HH_CANDIDATE_ID'] => $hhId,
                ],
                false,
                ['nTopCount' => 1],
                ['ID', 'PROPERTY_' . $this->arParams['PROP_FILE'], 'PROPERTY_' . $this->arParams['PROP_FILE_NAME']]
        );

        if ($row = $rsEl->Fetch()) {
            return [
                    'ELEMENT_ID' => (int)$row['ID'],
                    'FILE_ID'    => (int)($row['PROPERTY_' . $this->arParams['PROP_FILE'] . '_VALUE'] ?? 0),
                    'FILE_NAME'  => (string)($row['PROPERTY_' . $this->arParams['PROP_FILE_NAME'] . '_VALUE'] ?? ''),
            ];
        }

        return ['ELEMENT_ID' => 0, 'FILE_ID' => 0, 'FILE_NAME' => ''];
    }

    /**
     * Скачиваем бинарник по URL HH (с Bearer) и возвращаем тело
     */
    private function fetchBinary(string $accessToken, string $url, string &$error = ''): ?string
    {
        $error = '';

        $http = $this->httpClient($accessToken);
        $http->setRedirect(true);

        $body = $http->get($url);
        $status = (int)$http->getStatus();

        if ($body === false || $status >= 400) {
            $error = 'HH download error (status ' . $status . ')';
            return null;
        }

        return (string)$body;
    }

    /**
     * Делает file-array для свойства "Файл" из бинарного содержимого
     */
    private function makeFileArrayFromBody(string $body, string $fileName, string $contentType): array
    {
        $tmp = class_exists('\CTempFile')
                ? \CTempFile::GetFileName($fileName)
                : (sys_get_temp_dir() . '/' . uniqid('hh_', true) . '_' . preg_replace('/[^\pL\pN\.\-\_]+/u', '_', $fileName));

        if (function_exists('CheckDirPath')) {
            CheckDirPath($tmp);
        } else {
            @mkdir(dirname($tmp), 0777, true);
        }

        file_put_contents($tmp, $body);

        $file = \CFile::MakeFileArray($tmp);
        $file['name'] = $fileName;
        $file['type'] = $contentType;

        return $file;
    }

    /**
     * Универсальная отдача бинарника как "скачивание"
     */
    private function outputBinaryDownload(string $body, string $fileName, string $contentType): void
    {
        global $APPLICATION;

        $APPLICATION->RestartBuffer();
        while (ob_get_level()) { @ob_end_clean(); }

        $safeName = $this->sanitizeFilename($fileName);
        $utfName  = rawurlencode($fileName);

        header('X-Content-Type-Options: nosniff');
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . strlen($body));
        header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . $utfName);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        echo $body;
        die();
    }

    /**
     * Отдать файл из ИБ по fileId (без загрузки в память)
     */
    private function streamIblockFile(int $fileId, string $downloadName = ''): void
    {
        global $APPLICATION;

        $file = \CFile::GetFileArray($fileId);
        if (!$file) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Файл не найден';
            die();
        }

        $src = (string)($file['SRC'] ?? '');
        $contentType = (string)($file['CONTENT_TYPE'] ?? 'application/octet-stream');
        $name = $downloadName !== '' ? $downloadName : (string)($file['ORIGINAL_NAME'] ?? 'resume.pdf');

        $path = $_SERVER['DOCUMENT_ROOT'] . $src;

        $APPLICATION->RestartBuffer();
        while (ob_get_level()) { @ob_end_clean(); }

        $safeName = $this->sanitizeFilename($name);
        $utfName  = rawurlencode($name);

        header('X-Content-Type-Options: nosniff');
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . $utfName);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Expires: 0');

        if (is_file($path)) {
            header('Content-Length: ' . filesize($path));
            readfile($path);
            die();
        }

        // fallback (на случай нестандартного хранилища)
        $body = @file_get_contents($src);
        if ($body === false) {
            http_response_code(502);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Не удалось прочитать файл из хранилища';
            die();
        }

        header('Content-Length: ' . strlen($body));
        echo $body;
        die();
    }
}
