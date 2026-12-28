<?php
// .xls из HTML-таблицы, «История тикета» по REPORT
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('DisableEventsCheck', true);
define('STOP_STATISTICS', true);
define('PUBLIC_AJAX_MODE', true);

require $_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Context;
use Bitrix\Main\Web\Json;

if (!check_bitrix_sessid()) {
    http_response_code(403);
    die('Bad sessid');
}

$request       = Context::getCurrent()->getRequest();
$reportJson    = (string)$request->getPost('items');          // REPORT
$stagesMapJson = (string)$request->getPost('stages_by_id');   // stageId => title
$filename      = trim((string)$request->getPost('filename'));
$downloadToken = (string)$request->getPost('download_token');
if ($filename === '') { $filename = 'Отчет_История_тикетов.xls'; }

// Декод
$report    = [];
$stagesMap = [];
try { $report = $reportJson !== '' ? Json::decode($reportJson) : []; } catch (\Throwable $e) { $report = []; }
try { $stagesMap = $stagesMapJson !== '' ? Json::decode($stagesMapJson) : []; } catch (\Throwable $e) { $stagesMap = []; }
if (!is_array($report))    $report = [];
if (!is_array($stagesMap)) $stagesMap = [];

// Разрешённые статусы по названию
$allowedTitles = ['Новый','В работе','On Hold','Обработан'];

// Быстрая карта stageId -> allowed?
$allowedStageIds = [];
foreach ($stagesMap as $sid => $title) {
    if (in_array((string)$title, $allowedTitles, true)) {
        $allowedStageIds[(string)$sid] = true;
    }
}

// Хелперы
$pipelineNames = [13=>'КЦ', 14=>'B2B', 15=>'Logistic'];
$fmtDate = function($ts){
    $ts = (int)$ts;
    if ($ts <= 0) return '';
    return date('d.m.Y H:i:s', $ts);
};
$fmtHMS = function($sec){
    $sec = (int)$sec;
    $h = intdiv($sec, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    return sprintf('%02d:%02d:%02d', $h, $m, $s);
};
$groupByTime = function($sec){
    $h = $sec / 3600;
    if ($h < 1)  return '<1 час';
    if ($h < 3)  return '<3 часов';
    if ($h < 8)  return '<8 часов';
    if ($h < 24) return '<24 часов';
    return '≥24 часов';
};
$pipelineFromStageId = function($stageId) use ($pipelineNames){
    if (preg_match('~^DT1050_(\d+):~', (string)$stageId, $m)) {
        $pid = (int)$m[1];
        return $pipelineNames[$pid] ?? '';
    }
    return '';
};

// Превратим REPORT -> плоские строки истории
$rows = []; // каждая строка: 10 колонок как в таблице «История тикета»
foreach ($report as $userKey => $user) {
    $deals = $user['DEALS'] ?? [];
    if (!is_array($deals)) continue;

    foreach ($deals as $deal) {
        $dealId   = $deal['ID'] ?? '';
        $title    = (string)($deal['TITLE'] ?? '');
        $resume   = (string)($deal['RESUME'] ?? '');
        $deptDef  = (string)($deal['ASSIGNED_BY_DEPT'] ?? '');

        $hist = $deal['HISTORY_BY_STAGE'] ?? [];
        if (!is_array($hist)) continue;

        foreach ($hist as $h) {
            $sidFrom = (string)($h['UF_VALUE_FROM'] ?? '');
            if ($sidFrom === '') continue;

            // фильтр только по 4 статусам
            $titleFrom = $stagesMap[$sidFrom] ?? $sidFrom;
            $isAllowed = isset($allowedStageIds[$sidFrom]) || in_array($titleFrom, $allowedTitles, true);
            if (!$isAllowed) continue;

            $diff = (int)($h['tsDiff'] ?? 0);
            if ($diff <= 0) continue;

            $tsIn  = (int)($h['tsFrom'] ?? 0);
            $tsOut = (int)($h['tsTo'] ?? 0);

            $fio = trim((string)($h['CHANGED_BY_NAME'] ?? '').' '.(string)($h['CHANGED_BY_LAST_NAME'] ?? ''));
            $dept = (string)($h['CHANGED_BY_DEPT'] ?? '');
            if ($dept === '') $dept = $deptDef;

            $pipeline = $pipelineFromStageId($sidFrom);

            $rows[] = [
                'TICKET_ID'   => $dealId,
                'RESUME'      => ($resume !== '' ? $resume : $title),
                'STATUS'      => $titleFrom,
                'EXECUTOR'    => $fio,
                'PIPELINE'    => $pipeline,
                'DEPARTMENT'  => $dept,
                'DATE_IN'     => $fmtDate($tsIn),
                'DATE_OUT'    => $fmtDate($tsOut),
                'DURATION_HMS'=> $fmtHMS($diff),
                'TIME_GROUP'  => $groupByTime($diff),
            ];
        }
    }
}

// Заголовки и кука-токен
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.str_replace(['"',"\r","\n"], '', $filename).'"');
header('Cache-Control: max-age=0');

if ($downloadToken !== '') {
    setcookie('downloadToken', $downloadToken, [
        'expires' => time() + 600,
        'path'    => '/',
        'secure'  => false,
        'httponly'=> false,
        'samesite'=> 'Lax',
    ]);
}

// BOM для кириллицы
echo "\xEF\xBB\xBF";

// Стиль
$css = <<<HTML
<meta charset="UTF-8">
<style>
    table { border-collapse: collapse; }
    td, th { border:1px solid #999; padding:4px 6px; vertical-align:top; }
    .text { mso-number-format:"\\@"; }
    .dt   { mso-number-format:"dd.mm.yyyy hh:mm:ss"; }
</style>
HTML;
echo $css;

// Порядок колонок — как в твоей таблице
$columnTitles = [
    'TICKET_ID'    => 'ID тикета',
    'RESUME'       => 'Резюме',
    'STATUS'       => 'Статус',
    'EXECUTOR'     => 'Исполнитель',
    'PIPELINE'     => 'Воронка',
    'DEPARTMENT'   => 'Отдел',
    'DATE_IN'      => 'Время входа',
    'DATE_OUT'     => 'Время выхода',
    'DURATION_HMS' => 'Время в статусе',
    'TIME_GROUP'   => 'Группа по времени',
];

echo '<table><thead><tr>';
foreach ($columnTitles as $k => $t) {
    echo '<th>'.htmlspecialchars($t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</th>';
}
echo '</tr></thead><tbody>';

if ($rows) {
    foreach ($rows as $r) {
        echo '<tr>';
        foreach ($columnTitles as $k => $t) {
            $val = isset($r[$k]) ? (string)$r[$k] : '';
            $class = '';
            if (in_array($k, ['TICKET_ID'], true)) $class = 'text';
            if (in_array($k, ['DATE_IN','DATE_OUT'], true)) $class = 'dt';
            echo '<td'.($class ? ' class="'.$class.'"' : '').'>'
                . htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</td>';
        }
        echo '</tr>';
    }
} else {
    echo '<tr><td colspan="'.count($columnTitles).'">Нет данных</td></tr>';
}
echo '</tbody></table>';
exit;
