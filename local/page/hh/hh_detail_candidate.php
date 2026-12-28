<?php
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use Bitrix\Crm\Service\Container;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use \Bitrix\Crm\Service;

// === Хелпер для дат  ===
if (!function_exists('formatMonthYearRu')) {
    function formatMonthYearRu(?string $date): string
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
}

// Цвет для статуса HH по id
if (!function_exists('hhStatusClass')) {
    function hhStatusClass(?string $statusId): string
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
}

if (!function_exists('buildResumeFilename')) {
    function buildResumeFilename(array $data, string $ext = 'pdf'): string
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
}
/**
 * Функция для генерации HTML-контента (с плейсхолдером #HFS_SALARY_TXT#)
 */
function generateResumeHtml($data) {
    ob_start();
    ?>
    <div class="hh-header">
        <?php
        $photoUrl = $data['photo']['medium'] ?? null;
        $photoBlock = $photoUrl
                ? '<div class="hh-photo" style="background-image:url(#HFS_DETAIL_PICTURE_SRC#)"></div>'
                : '<div class="hh-photo"><svg viewBox="0 0 102 102" xmlns="http://www.w3.org/2000/svg">
                <circle cx="51" cy="51" r="51" fill="#2ecc71"></circle>
                <g transform="translate(23,20) scale(2)">
                <path fill="#fff" d="M25.197 29.5091C26.5623 29.0513 27.3107 27.5994 27.0337 26.1625L26.6445 24.143C26.4489 22.8806 25.0093 21.4633 21.7893 20.6307C20.6983 20.3264 19.6613 19.8546 18.7152 19.232C18.5082 19.1138 18.5397 18.0214 18.5397 18.0214L17.5026 17.8636C17.5026 17.7749 17.4139 16.4649 17.4139 16.4649C18.6548 16.048 18.5271 13.5884 18.5271 13.5884C19.3151 14.0255 19.8283 12.0791 19.8283 12.0791C20.7604 9.37488 19.3642 9.53839 19.3642 9.53839C19.6085 7.88753 19.6085 6.20972 19.3642 4.55887C18.7435 -0.917471 9.39785 0.569216 10.506 2.35777C7.77463 1.85466 8.39788 8.06931 8.39788 8.06931L8.99031 9.67863C8.16916 10.2112 8.33041 10.8225 8.51054 11.5053C8.58564 11.7899 8.66401 12.087 8.67586 12.396C8.73309 13.9469 9.68211 13.6255 9.68211 13.6255C9.7406 16.1851 11.0028 16.5184 11.0028 16.5184C11.2399 18.1258 11.0921 17.8523 11.0921 17.8523L9.9689 17.9881C9.9841 18.3536 9.95432 18.7197 9.88022 19.078C9.2276 19.3688 8.82806 19.6003 8.43247 19.8294C8.0275 20.064 7.62666 20.2962 6.9627 20.5873C4.42693 21.6985 1.8838 22.3205 1.39387 24.2663C1.28119 24.7138 1.1185 25.4832 0.962095 26.2968C0.697567 27.673 1.44264 29.0328 2.74873 29.4755C5.93305 30.5548 9.46983 31.1912 13.2024 31.2728H14.843C18.5367 31.192 22.0386 30.5681 25.197 29.5091Z"/></g></svg></div>';
        ?>
        <?=$photoBlock?>
        <div class="hh-header-info">
            <h2><?=htmlspecialchars(trim(($data['first_name'] ?? '').' '.($data['last_name'] ?? '')))?></h2>
            <p><?=htmlspecialchars($data['gender']['name'] ?? '')?>, <?=htmlspecialchars($data['age'] ?? '')?> лет</p>
            <p><?=htmlspecialchars($data['area']['name'] ?? '')?></p>
            <?php
            $hhStatusId   = $data['job_search_status']['id'] ?? '';
            $hhStatusName = $data['job_search_status']['name'] ?? '—';
            $hhStatusCss  = hhStatusClass($hhStatusId);
            ?>
            <div class="hh-status <?=htmlspecialchars($hhStatusCss)?>">
                <?=htmlspecialchars($hhStatusName)?>
            </div>
            <p style="font-size:13px;color:#888;margin-top:4px;">
                Дата обновления в hh <?=!empty($data['updated_at']) ? date('d.m.Y', strtotime($data['updated_at'])) : ''?>
            </p>
            <p class="hfs-salary">#HFS_SALARY_TXT#</p>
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

            foreach ($contacts as $c) {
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
                    $nameLower = mb_strtolower($typeName);

                    $icon = '';
                    if (strpos($nameLower, 'whatsapp') !== false) {
                        $icon = '<svg class="hh-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="11" fill="#22c55e"/>
                            <path d="M9.2 7.5c.2-.4.3-.6.7-.6h.6c.2 0 .5.1.6.4l.6 1.4c.1.3 0 .6-.1.8l-.4.5c-.1.1-.1.3 0 .4a6 6 0 0 0 2.9 2.9c.1.1.3.1.4 0l.5-.4c.2-.1.5-.2.8-.1l1.4.6c.3.1.4.4.4.6v.6c0 .4-.2.6-.6.7-1 .3-1.9.4-2.9.2-1.4-.2-2.8-.9-4-1.9s-2-2.5-2.3-4c-.2-1 .0-2 .3-3Z" fill="white"/>
                        </svg>';
                    } elseif (strpos($nameLower, 'viber') !== false) {
                        $icon = '<svg class="hh-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                            <rect x="3" y="3" width="18" height="18" rx="6" fill="#7c3aed"/>
                            <path d="M9 7.5h3.2c2 0 3.3 1.3 3.3 3.3v2.7c0 .4-.3.7-.7.7h-.4l-.4 1.4a.6.6 0 0 1-.8.4l-1.8-.8H9.8C7.8 15.2 6.5 14 6.5 12V10c0-1.9 1.3-3 2.5-3Z" fill="white"/>
                            <path d="M12.8 8.5c1 .1 1.7.7 1.8 1.8" stroke="white" stroke-width="1" stroke-linecap="round"/>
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
                    } else {
                        $icon = '<svg class="hh-icon" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="12" cy="12" r="11" fill="#e5e7eb" stroke="#9ca3af" stroke-width="1"/>
                            <path d="M12 1.5a15 15 0 0 0 0 21M12 1.5a15 15 0 0 1 0 21" stroke="#9ca3af" stroke-width="1" fill="none"/>
                            <path d="M3 12h18M4.5 7h15M4.5 17h15" stroke="#9ca3af" stroke-width="1" fill="none"/>
                        </svg>';
                    }

                    $links[] = ['url' => $url, 'label' => $label, 'icon' => $icon];
                }
            }

            $itemsPrinted = 0;

            if ($phone) {
                $formatted = $phone['value']['formatted'] ?? $phone['contact_value'] ?? '';
                $telHref = preg_replace('/\D+/', '', $formatted);
                $preferred = !empty($phone['preferred']);
                ?>
                <div class="hh-contact-item">
                    <a href="tel:<?=htmlspecialchars($telHref)?>" class="hh-contact-phone"><?=htmlspecialchars($formatted)?></a>
                    <?php if ($preferred): ?>
                        <span class="hh-contact-meta">Предпочтительная связь</span>
                    <?php endif; ?>
                </div>
                <?php
                $itemsPrinted++;
            }

            if ($email) {
                if ($itemsPrinted > 0): ?><span class="hh-contact-sep">&middot;</span><?php endif;
                $emailValue = $email['value'] ?? $email['contact_value'] ?? '';
                ?>
                <div class="hh-contact-item">
                    <span class="hh-contact-email-icon">✉</span>
                    <a href="mailto:<?=htmlspecialchars($emailValue)?>" class="hh-contact-email"><?=htmlspecialchars($emailValue)?></a>
                </div>
                <?php
                $itemsPrinted++;
            }

            foreach ($links as $link) {
                if ($itemsPrinted > 0): ?><span class="hh-contact-sep">&middot;</span><?php endif; ?>
                <a href="<?=htmlspecialchars($link['url'])?>" class="hh-contact-link" target="_blank" rel="noopener noreferrer">
                    <span class="hh-contact-link-icon"><?=$link['icon']?></span>
                    <span><?=htmlspecialchars($link['label'])?></span>
                </a>
                <?php
                $itemsPrinted++;
            }

            if ($itemsPrinted === 0): ?>
                <span class="hh-contact-meta">Контакты скрыты</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="resume-section">
        <h3 class="hh-title"><?=htmlspecialchars($data['title'] ?? '')?></h3>
        <div>
            <?php
            if (!empty($data['professional_roles'])) {
                foreach ($data['professional_roles'] as $professional_roles) {
                    echo '<div>Специализации: ' . htmlspecialchars($professional_roles['name'] ?? '') . '</div>';
                }
            }
            ?>
        </div>
    </div>

    <div class="resume-section">
        <?php
        $totalMonths = $data['total_experience']['months'] ?? 0;
        $experienceText = 'Нет опыта';

        if ($totalMonths > 0) {
            $years = floor($totalMonths / 12);
            $months = $totalMonths % 12;

            if ($years > 0 && $months > 0) {
                $experienceText = "{$years} " . ($years == 1 ? "год" : ($years < 5 ? "года" : "лет")) . " {$months} " . ($months == 1 ? "месяц" : ($months < 5 ? "месяца" : "месяцев"));
            } elseif ($years > 0) {
                $experienceText = "{$years} " . ($years == 1 ? "год" : ($years < 5 ? "года" : "лет"));
            } else {
                $experienceText = "{$months} " . ($months == 1 ? "месяц" : ($months < 5 ? "месяца" : "месяцев"));
            }
        }
        ?>

        <h3>Опыт работы: <?=htmlspecialchars($experienceText)?></h3>

        <?php if (!empty($data['experience'])): ?>
            <ul style="list-style:none; padding:0; margin:0;">
                <?php foreach ($data['experience'] as $exp): ?>
                    <li style="margin-bottom:20px;">
                        <b><?=htmlspecialchars($exp['position'] ?? '—')?></b>
                        — <?=htmlspecialchars($exp['company'] ?? '—')?><br>

                        <small>
                            <?= htmlspecialchars(formatMonthYearRu($exp['start'] ?? '')) ?>
                            –
                            <?= !empty($exp['end'])
                                    ? htmlspecialchars(formatMonthYearRu($exp['end']))
                                    : 'по настоящее время' ?>
                        </small>

                        <?php if (!empty($exp['area']['name'])): ?>
                            , <?=htmlspecialchars($exp['area']['name'])?>
                        <?php endif; ?>

                        <?php if (!empty($exp['description'])): ?>
                            <div style="margin-top:5px; white-space:pre-line; color:#555;">
                                <?=nl2br(htmlspecialchars(trim($exp['description'])))?>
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

        <?php
        $education = $data['education'] ?? [];
        if (!empty($education['level']['name'])): ?>
            <p><b>Уровень:</b> <?=htmlspecialchars($education['level']['name'])?></p>
        <?php endif; ?>

        <?php if (!empty($education['primary'])): ?>
            <ul style="list-style:none; padding:0; margin:0;">
                <?php foreach ($education['primary'] as $edu): ?>
                    <li style="margin-bottom:10px;">
                        <b><?=htmlspecialchars($edu['name'] ?? '—')?></b>
                        <?php if (!empty($edu['organization'])): ?>
                            — <?=htmlspecialchars($edu['organization'])?>
                        <?php endif; ?>

                        <?php if (!empty($edu['result'])): ?>
                            <br><small>Специальность: <?=htmlspecialchars($edu['result'])?></small>
                        <?php endif; ?>

                        <?php if (!empty($edu['year'])): ?>
                            <br><small>Год окончания: <?=htmlspecialchars($edu['year'])?></small>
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
                        <b><?=htmlspecialchars($add['name'] ?? '—')?></b>
                        <?php if (!empty($add['organization'])): ?>
                            — <?=htmlspecialchars($add['organization'])?>
                        <?php endif; ?>

                        <?php if (!empty($add['result'])): ?>
                            <br><small>Результат: <?=htmlspecialchars($add['result'])?></small>
                        <?php endif; ?>

                        <?php if (!empty($add['year'])): ?>
                            <br><small>Год: <?=htmlspecialchars($add['year'])?></small>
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
                <?php foreach ($data['skill_set'] as $skill): ?>
                    <li><?=htmlspecialchars($skill)?></li>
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
                <?php foreach ($data['language'] as $lang): ?>
                    <li><?=htmlspecialchars($lang['name'] ?? '')?> — <?=htmlspecialchars($lang['level']['name'] ?? '')?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p>Нет данных</p>
        <?php endif; ?>
    </div>

    <?php if (!empty($data['skills'])): ?>
        <div class="resume-section">
            <h3>Обо мне</h3>
            <p><?=htmlspecialchars($data['skills'])?></p>
        </div>
    <?php endif; ?>

    <?php
    return ob_get_clean();
}

/**
 * =========================
 * AJAX/GET обработчики
 * =========================
 */
$request = Context::getCurrent()->getRequest();

/**
 * GET: Скачать файл из свойства FILE
 */
if (
        strtoupper($request->getRequestMethod()) === 'GET'
        && ($request->get('download') === 'Y' || $request->get('download') === '1')
) {
    if (!check_bitrix_sessid()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Bad sessid';
        die();
    }

    Loader::includeModule('iblock');

    $elemid = (int)$request->get('elemid');
    if ($elemid <= 0) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Bad elemid';
        die();
    }

    $iblockId = (int)\Hfs\Utils\Helper\General::getIbIdByCode('VACANCY_RESUME');
    if ($iblockId <= 0) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'IBLOCK not found';
        die();
    }

    $rs = CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, 'ID' => $elemid, 'ACTIVE' => 'Y'],
            false,
            ['nTopCount' => 1],
            ['ID', 'PROPERTY_FILE', 'PROPERTY_FILE_NAME']
    );

    $row = $rs->Fetch();
    $raw = $row['PROPERTY_FILE_VALUE'] ?? 0;

    // FILE может быть массивом (если свойство множественное)
    $fileId = is_array($raw) ? (int)($raw[0] ?? 0) : (int)$raw;
    $fileNameProp = (string)($row['PROPERTY_FILE_NAME_VALUE'] ?? '');

    if ($fileId <= 0) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Файл в свойстве FILE не найден';
        die();
    }

    $file = \CFile::GetFileArray($fileId);
    if (!$file) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Файл не найден';
        die();
    }

    $src = (string)($file['SRC'] ?? '');
    $path = $_SERVER['DOCUMENT_ROOT'] . $src;

    $downloadName = $fileNameProp ?: ((string)($file['ORIGINAL_NAME'] ?? 'resume.pdf'));
    $contentType  = (string)($file['CONTENT_TYPE'] ?? 'application/octet-stream');

    global $APPLICATION;
    $APPLICATION->RestartBuffer();
    while (ob_get_level()) { @ob_end_clean(); }

    $safeName = str_replace(['"', "'", "\\", "\r", "\n"], '', $downloadName);
    $safeName = trim($safeName) ?: 'resume.pdf';
    $utfName  = rawurlencode($downloadName);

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

    $body = @file_get_contents($src);
    if ($body === false) {
        http_response_code(502);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Не удалось прочитать файл';
        die();
    }

    header('Content-Length: ' . strlen($body));
    echo $body;
    die();
}

/**
 * POST(AJAX): Обновить резюме + сохранить PDF в FILE (+ FILE_NAME)
 */
if (
        $request->isPost()
        && $request->getPost('update_to_block')
        && ($request->isAjaxRequest() || $request->getPost('ajax') === 'Y')
) {
    if (!check_bitrix_sessid()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Bad sessid']);
        die();
    }

    Loader::includeModule('iblock');
    Loader::includeModule('crm');

    global $USER;

    $elemid   = (int)$request->getPost('elemid');
    $iblockId = (int)$request->getPost('iblockId');
    $cardId   = (int)$request->getPost('cardId');

    // Токен + ENTITY
    $moduleId = 'hfs.integration';
    $api = [
            'access_token' => Option::get($moduleId, 'hh_api_access_token', ''),
            'crm_hfs_hr_candidate_database' => Option::get($moduleId, 'hh_api_crm_hfs_hr_candidate_database', ''),
    ];

    if (empty($api['access_token'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => '❌ Требуется настройка access_token в модуле интеграции']);
        die();
    }

    $ENTITY_TYPE_ID = (int)$api['crm_hfs_hr_candidate_database'];
    $factory = Container::getInstance()->getFactory($ENTITY_TYPE_ID);

    $existing = $factory->getItems([
            'filter' => ['=ID' => $cardId],
            'select' => ['ID', 'UF_CRM_9_HH_ID'],
            'limit'  => 1,
    ]);

    $resumeId = '';
    if (!empty($existing)) {
        $item = reset($existing);
        $resumeId = (string)$item->get('UF_CRM_9_HH_ID');
    }

    if ($resumeId === '') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => '❌ В CRM карточке не найден UF_CRM_9_HH_ID']);
        die();
    }

    // HH запрос
    $http = new HttpClient();
    $http->setHeader('Authorization', 'Bearer ' . $api['access_token']);
    $http->setHeader('User-Agent', 'HfsBitrixEmployerIntegration/1.0');

    $resumeUrl = 'https://api.hh.kz/resumes/' . $resumeId . '?' . http_build_query([
                    'with_job_search_status' => true,
            ]);

    $response = $http->get($resumeUrl);
    $data = json_decode($response, true);

    if (isset($data['errors'])) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Ошибка при получении данных HH', 'raw' => $response]);
        die();
    }

    // --- Скачиваем PDF и готовим FILE ---
    $pdfFileArr = null;
    $pdfFileName = '';
    $pdfUrl = (string)($data['download']['pdf']['url'] ?? '');

    if ($pdfUrl !== '') {
        $pdfFileName = buildResumeFilename($data, 'pdf');

        $http->setRedirect(true);
        $pdfBody = $http->get($pdfUrl);
        $pdfStatus = (int)$http->getStatus();

        if ($pdfBody !== false && $pdfStatus < 400) {
            $tmp = class_exists('\CTempFile')
                    ? \CTempFile::GetFileName('hh_' . $resumeId . '.pdf')
                    : (sys_get_temp_dir() . '/' . uniqid('hh_', true) . '_' . $pdfFileName);

            if (function_exists('CheckDirPath')) {
                CheckDirPath($tmp);
            } else {
                @mkdir(dirname($tmp), 0777, true);
            }

            file_put_contents($tmp, (string)$pdfBody);

            $pdfFileArr = \CFile::MakeFileArray($tmp);
            $pdfFileArr['name'] = $pdfFileName;
            $pdfFileArr['type'] = 'application/pdf';
        }
    }

    $FIO = (!empty($data['first_name']))
            ? trim(($data['first_name'] ?? '') . ' ' . ($data['last_name'] ?? ''))
            : 'ФИО скрыто';

    $salaryUp = !empty($data['salary'])
            ? ($data['salary']['amount'] . '|' . $data['salary']['currency'])
            : '';

    $sHtml = generateResumeHtml($data);

    // Обновляем элемент инфоблока
    // -------------------------
// helpers контактов
// -------------------------
    $phone = '';
    $email = '';
    $telegram = '';
    $skype = '';

    $contacts = (array)($data['contact'] ?? []);
    foreach ($contacts as $c) {
        $kind = mb_strtolower((string)($c['kind'] ?? ''));
        $typeId = mb_strtolower((string)($c['type']['id'] ?? ''));
        $typeName = mb_strtolower((string)($c['type']['name'] ?? ''));

        $val = (string)($c['contact_value']
                ?? ($c['value']['formatted'] ?? ($c['value'] ?? ''))
        );
        $val = trim($val);

        // phone
        if ($phone === '' && ($kind === 'phone' || $typeId === 'cell' || str_contains($typeName, 'телефон'))) {
            if ($val !== '') $phone = $val;
            continue;
        }

        // email
        if ($email === '' && ($kind === 'email' || $typeId === 'email' || str_contains($typeName, 'email'))) {
            if ($val !== '') $email = $val;
            continue;
        }

        // telegram
        if ($telegram === '' && (str_contains($typeName, 'telegram') || $kind === 'telegram' || str_contains($val, 't.me'))) {
            if ($val !== '') $telegram = $val;
            continue;
        }

        // skype
        if ($skype === '' && (str_contains($typeName, 'skype') || $kind === 'skype')) {
            if ($val !== '') $skype = $val;
            continue;
        }
    }

// последняя работа
    $lastJobCompany  = (string)($data['experience'][0]['company'] ?? '');
    $lastJobPosition = (string)($data['experience'][0]['position'] ?? '');

    $lastName   = (string)($data['last_name'] ?? '');
    $firstName  = (string)($data['first_name'] ?? '');
    $middleName = (string)($data['middle_name'] ?? '');
    $birthDate  = (string)($data['birth_date'] ?? '');

// -------------------------
// 1) Update только полей элемента (БЕЗ PROPERTY_VALUES)
// -------------------------
    $el = new CIBlockElement();

    $arUpdateFields = [
            "MODIFIED_BY"      => (int)$USER->GetID(),
            "IBLOCK_ID"        => $iblockId,
            "NAME"             => $FIO,
            "DETAIL_TEXT"      => $sHtml,
            "DETAIL_TEXT_TYPE" => "html",
            "ACTIVE"           => "Y",
    ];

    $ok = $el->Update($elemid, $arUpdateFields);
    if (!$ok) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $el->LAST_ERROR]);
        die();
    }

// -------------------------
// 2) Обновляем свойства через SetPropertyValuesEx (не сбрасывает остальные)
// -------------------------
    $propsUpdate = [
        // обязательные/ключевые
            'VACANCY_CANDIDATE_CARD' => [(int)$cardId],
            'JSON'                  => (string)$response,
            'SALARY'                => (string)$salaryUp,
            'HH_CANDIDATE_ID'       => (string)($data['id'] ?? $resumeId),

        // поля из скрина
            'LAST_NAME'             => $lastName,
            'FIRST_NAME'            => $firstName,
            'MIDDLE_NAME'           => $middleName,
            'PHONE'                 => $phone,
            'EMAIL'                 => $email,
            'TELEGRAM'              => $telegram,
            'SKYPE'                 => $skype,
            'LAST_JOB_POSITION'     => $lastJobPosition,
            'LAST_JOB_COMPANY'      => $lastJobCompany,
            'DATE_OF_BIRTH'         => $birthDate,
    ];

// файл (только если скачали)
    if ($pdfFileArr) {
        $propsUpdate['FILE'] = $pdfFileArr;         // тип "Файл"
        $propsUpdate['FILE_NAME'] = $pdfFileName;   // строка
    }

    CIBlockElement::SetPropertyValuesEx($elemid, $iblockId, $propsUpdate);

    // Перечитаем FILE после Update → чтобы корректно активировать кнопку
    $newFileId = 0;
    $rs = CIBlockElement::GetList(
            [],
            ['IBLOCK_ID' => $iblockId, 'ID' => $elemid, 'ACTIVE' => 'Y'],
            false,
            ['nTopCount' => 1],
            ['ID', 'PROPERTY_FILE']
    );
    if ($r = $rs->Fetch()) {
        $v = $r['PROPERTY_FILE_VALUE'] ?? 0;
        $newFileId = is_array($v) ? (int)($v[0] ?? 0) : (int)$v;
    }

    $downloadUrl = '';
    if ($newFileId > 0) {
        global $APPLICATION;
        $downloadUrl = $APPLICATION->GetCurPageParam(
                'download=Y&elemid='.(int)$elemid.'&sessid='.bitrix_sessid(),
                ['download','elemid','sessid']
        );
    }

    // картинка
    $detailPictureSrc = '';
    $row = CIBlockElement::GetByID($elemid)->GetNext();
    if (!empty($row['DETAIL_PICTURE'])) {
        $detailPictureSrc = \CFile::GetPath((int)$row['DETAIL_PICTURE']);
    }

    // TIMESTAMP_X
    $modifiedDate = date('d.m.Y');
    if (!empty($row['TIMESTAMP_X'])) {
        $modifiedDate = date('d.m.Y', strtotime($row['TIMESTAMP_X']));
    }

    // Зарплата
    $isShowSalary = \Hfs\Hr\IntegrationHh::checkAccess();
    $salaryTxt = ($isShowSalary && $salaryUp !== '')
            ? ('Ожидаемая з/п: ' . $salaryUp)
            : '';

    $renderedHtml = str_replace('#HFS_SALARY_TXT#', $salaryTxt, $sHtml);
    $renderedHtml = str_replace('#HFS_DETAIL_PICTURE_SRC#', htmlspecialcharsbx($detailPictureSrc), $renderedHtml);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
            'success'      => true,
            'modifiedDate' => $modifiedDate,
            'html'         => $renderedHtml,
            'downloadUrl'  => $downloadUrl,
            'hasFile'      => ($newFileId > 0),
    ]);
    die();
}

/**
 * =========================
 * Обычная отрисовка страницы
 * =========================
 */

$APPLICATION->SetTitle("Резюме кандидата HH.KZ");
\Bitrix\Main\UI\Extension::load([
        'ui.buttons',
        'ui.sidepanel-content',
        'ui.design-tokens'
]);
\Bitrix\Main\UI\Extension::load("ui.forms");

Loader::includeModule("iblock");

$cardId = (int)($_REQUEST['cardId'] ?? 0);

// Приоритет: файл в карточке кандидата (UF_RESUME_FILE)
$container = Service\Container::getInstance();
$factory = $container->getFactory(1062);
$item = $factory->getItem($cardId);

$UF_RESUME_FILE_ID = 0;
$ufVal = $item ? $item->get('UF_RESUME_FILE') : null;
if (is_array($ufVal)) {
    $UF_RESUME_FILE_ID = (int)($ufVal[0] ?? 0);
} else {
    $UF_RESUME_FILE_ID = (int)$ufVal;
}

if ($UF_RESUME_FILE_ID > 0) {
    $resumeFile = \CFile::GetPath($UF_RESUME_FILE_ID);
    if ($resumeFile && file_exists($_SERVER['DOCUMENT_ROOT'] . $resumeFile)) {
        $APPLICATION->IncludeComponent(
                "bitrix:pdf.viewer",
                "",
                [
                        "HEIGHT" => "600",
                        "IFRAME" => "Y",
                        "PATH" => $resumeFile,
                        "PRINT" => "N",
                        "PRINT_URL" => "",
                        "TITLE" => "",
                        "VIEWER_ID" => "",
                        "WIDTH" => "900"
                ]
        );
        die();
    }
}

$iblockId = \Hfs\Utils\Helper\General::getIbIdByCode('VACANCY_RESUME');
$IBLOCK_ID = (int)$iblockId;

$arFilter = [
        'IBLOCK_ID' => $IBLOCK_ID,
        'ACTIVE' => 'Y',
        'PROPERTY_VACANCY_CANDIDATE_CARD' => $cardId
];

$res = CIBlockElement::GetList([], $arFilter, false, false, [
        'ID', 'NAME', 'DETAIL_TEXT', 'PREVIEW_TEXT','TIMESTAMP_X',
        'DETAIL_PICTURE',
        'PROPERTY_VACANCY_CANDIDATE_CARD',
        'PROPERTY_JSON',
        'PROPERTY_SALARY',
        'PROPERTY_FILE',
        'PROPERTY_FILE_NAME',
        'PROPERTY_SOURCE',
]);

$fieldsId = 0;
$salary = '';
$salaryTxt = "";
$isShowSalary = false;
$DETAIL_TEXT = '';
$modifiedDate = '';
$detailPictureSrc = '';
$detailPictureId  = 0;

$fileId = 0;
$fileNameProp = '';
$resumeFile = '';

if ($element = $res->GetNextElement()) {
    $fields = $element->GetFields();

    $fieldsId = (int)$fields['ID'];
    $salary = (string)($fields['PROPERTY_SALARY_VALUE'] ?? '');
    $modifiedDate = !empty($fields['TIMESTAMP_X']) ? $fields['TIMESTAMP_X'] : '';
    $DETAIL_TEXT = (string)($fields['DETAIL_TEXT'] ?? '');

    $detailPictureId = (int)($fields['DETAIL_PICTURE'] ?? 0);
    $detailPictureSrc = $detailPictureId > 0 ? \CFile::GetPath($detailPictureId) : '';

    $isShowSalary = \Hfs\Hr\IntegrationHh::checkAccess();

    // FILE может быть массивом
    $raw = $fields['PROPERTY_FILE_VALUE'] ?? 0;
    $fileId = is_array($raw) ? (int)($raw[0] ?? 0) : (int)$raw;

    $fileNameProp = (string)($fields['PROPERTY_FILE_NAME_VALUE'] ?? '');

    if ($fileId > 0) {
        $resumeFile = \CFile::GetPath($fileId);
    }
} else {
    echo "❌ Резюме не найдено";
    die();
}

if ($isShowSalary && $salary !== '') {
    $salaryTxt = 'Ожидаемая з/п: ' . $salary;
}

// downloadUrl только если файл есть
$downloadUrl = '';
if ($fieldsId > 0 && $fileId > 0) {
    $downloadUrl = $APPLICATION->GetCurPageParam(
            'download=Y&elemid=' . (int)$fieldsId . '&sessid=' . bitrix_sessid(),
            ['download','elemid','sessid']
    );
}
?>
<style>
    body {
        font-family: "Inter", "Helvetica Neue", Arial, sans-serif;
        background-color: #f9fafb;
        color: #222;
    }
    .resume-container {
        max-width: 900px;
        margin: 30px auto;
        background: #fff;
        border-radius: 14px;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        padding: 30px 40px;
    }
    .hh-header { display: flex; align-items: center; margin-bottom: 25px; }
    .hh-photo {
        width: 80px; height: 80px; border-radius: 50%;
        overflow: hidden; background: #ddd center/cover no-repeat;
        margin-right: 20px; flex-shrink: 0;
    }
    .hh-header-info h2 { margin: 0; font-size: 20px; }
    .hh-header-info p { margin: 4px 0; color: #666; }

    .hh-status{
        display: inline-flex; align-items: center; gap: 6px;
        padding: 4px 10px; border-radius: 6px; font-size: 13px;
        margin-top: 6px; border: 1px solid transparent;
    }
    .hh-status--green  { background:#e7f6ef; color:#2b9348; border-color:#b9e2c2; }
    .hh-status--blue   { background:#eef6ff; color:#1d4ed8; border-color:#c7ddff; }
    .hh-status--gray   { background:#f3f4f6; color:#374151; border-color:#e5e7eb; }
    .hh-status--amber  { background:#fff7ed; color:#b45309; border-color:#fed7aa; }
    .hh-status--purple { background:#f5f3ff; color:#6d28d9; border-color:#ddd6fe; }

    .resume-section { margin-top: 25px; }
    .resume-section h3 {
        font-size: 16px; border-bottom: 1px solid #eee;
        padding-bottom: 5px; margin-bottom: 15px;
    }

    .hh-btn-primary {
        display: inline-flex; align-items: center; justify-content: center;
        padding: 8px 18px; border-radius: 999px; font-weight: 500;
        font-size: 14px; text-decoration: none; border: 1px solid transparent;
        cursor: pointer; white-space: nowrap;
        background: #1cae6a; color: #fff;
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.35);
    }
    .hh-btn-primary:hover { background: #00904d; }
    .hh-btn-primary:disabled { opacity: .6; cursor: not-allowed; }

    .hh-btn-print {
        display: inline-flex; align-items: center; justify-content: center;
        padding: 8px 18px; border-radius: 999px; font-weight: 500;
        font-size: 14px; text-decoration: none; border: 1px solid transparent;
        cursor: pointer; white-space: nowrap;
        background: #2067b0; color: #fff;
        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.35);
    }
    .hh-btn-print:hover { background: #3273b6; }
    .hh-btn-print:disabled { opacity: .6; cursor: not-allowed; }

    .hh-btn-secondary{
        display:inline-flex; align-items:center; justify-content:center;
        padding:8px 18px; border-radius:999px; font-weight:500; font-size:14px;
        text-decoration:none; border:1px solid transparent; cursor:pointer; white-space:nowrap;
        background:#eef3ff; color:#2563eb; border-color:#d0ddff;
    }
    .hh-btn-secondary:hover{ background:#e0e9ff; }
    .hh-btn-secondary.is-disabled { opacity:.6; pointer-events:none; }

    .hh-title { display:block; white-space:normal; overflow-wrap:anywhere; word-break:break-word; }
</style>

<div class="resume-container">
    <?php if ($fieldsId): ?>
        <div>
            Дата последнего обновления в базе:
            <span id="crmModifiedDate"><?=htmlspecialchars($modifiedDate)?></span>
        </div>

        <br>

        <div>
            <form id="resumeUpdateForm" method="post" action="">
                <?=bitrix_sessid_post()?>
                <input type="hidden" name="ajax" value="Y">
                <input type="hidden" name="elemid" value="<?=htmlspecialchars($fieldsId)?>">
                <input type="hidden" name="iblockId" value="<?=htmlspecialchars($iblockId)?>">
                <input type="hidden" name="cardId" value="<?=htmlspecialchars($cardId)?>">
                <input type="hidden" name="update_to_block" value="1">

                <button type="submit" class="hh-btn-primary" id="btnUpdateResume">Обновить</button>
                <button type="button" class="hh-btn-print" id="btnPrint">Распечатать</button>

                <a
                        id="btnDownloadResume"
                        class="hh-btn-secondary <?= $downloadUrl ? '' : 'is-disabled' ?>"
                        href="<?= $downloadUrl ? htmlspecialcharsbx($downloadUrl) : 'javascript:void(0)' ?>"
                        aria-disabled="<?= $downloadUrl ? 'false' : 'true' ?>"
                >
                    Скачать резюме
                </a>
            </form>
        </div>

        <div id="resumeHtml">
            <?php
            if (!empty($DETAIL_TEXT)) {
                $DETAIL_TEXT = str_replace('#HFS_SALARY_TXT#', $salaryTxt, $DETAIL_TEXT);
                $DETAIL_TEXT = str_replace('#HFS_DETAIL_PICTURE_SRC#', htmlspecialcharsbx($detailPictureSrc), $DETAIL_TEXT);
                echo $DETAIL_TEXT;
            } elseif (!empty($resumeFile)) {
                $APPLICATION->IncludeComponent(
                        "bitrix:pdf.viewer",
                        "",
                        [
                                "HEIGHT" => "600",
                                "IFRAME" => "Y",
                                "PATH" => $resumeFile,
                                "PRINT" => "N",
                                "PRINT_URL" => "",
                                "TITLE" => "",
                                "VIEWER_ID" => "",
                                "WIDTH" => "900"
                        ]
                );
            }
            ?>
        </div>
    <?php endif; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const form = document.getElementById('resumeUpdateForm');
        if (!form) return;

        const btnPrint = document.getElementById('btnPrint');
        if (btnPrint) {
            btnPrint.addEventListener('click', () => window.print());
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const btn = document.getElementById('btnUpdateResume');
            if (btn) btn.disabled = true;

            try {
                const fd = new FormData(form);

                const res = await fetch(window.location.href, {
                    method: 'POST',
                    body: fd,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });

                const json = await res.json();

                if (!json.success) {
                    alert(json.message || 'Ошибка обновления');
                    return;
                }

                const dateNode = document.getElementById('crmModifiedDate');
                if (dateNode) dateNode.textContent = json.modifiedDate || '';

                const htmlNode = document.getElementById('resumeHtml');
                if (htmlNode) htmlNode.innerHTML = json.html || '';

                // обновляем ссылку на скачивание
                const dl = document.getElementById('btnDownloadResume');
                if (dl && json.downloadUrl) {
                    dl.href = json.downloadUrl;
                    dl.classList.remove('is-disabled');
                    dl.setAttribute('aria-disabled', 'false');
                }

            } catch (err) {
                console.error(err);
                alert('Ошибка сети / неверный ответ сервера');
            } finally {
                if (btn) btn.disabled = false;
            }
        });
    });
</script>