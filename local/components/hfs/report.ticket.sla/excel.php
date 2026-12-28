<?php
define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('DisableEventsCheck', true);
define('STOP_STATISTICS', true);
define('PUBLIC_AJAX_MODE', true);

require $_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php';

use Bitrix\Main\Context;
use Bitrix\Main\Web\Json;

if (!check_bitrix_sessid()) {
    http_response_code(403);
    die('Bad sessid');
}

$request       = Context::getCurrent()->getRequest();
$itemsJson     = (string)$request->getPost('items');
$filename      = trim((string)$request->getPost('filename'));
$downloadToken = (string)$request->getPost('download_token');

if ($filename === '') {
    $filename = 'Тикеты: Отчет SLA.xls';
}

$items = [];
if ($itemsJson !== '') {
    try {
        $items = Json::decode($itemsJson);
        if (!is_array($items)) {
            $items = [];
        }
    } catch (\Throwable $e) {
        $items = [];
    }
}

// Чистим буферы и перезапускаем
while (ob_get_level()) { ob_end_clean(); }
global $APPLICATION;
$APPLICATION->RestartBuffer();

if ($downloadToken !== '') {
    setcookie('downloadToken', $downloadToken, 0, '/', '', false, false);
}

// Excel headers
header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.basename($filename).'"; filename*=UTF-8\'\''.rawurlencode($filename));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: public');
echo "\xEF\xBB\xBF"; // BOM

// Колонки экспорта (фиксированный порядок)
$columnTitles = [
        'ID'            => 'ID',
        'TITLE'         => 'Тикет',
        'RESUME'        => 'Резюме',
        'ASSIGNED_NAME'   => 'Ответственный',
        'CREATED_TIME'  => 'Создан',
        'STAGE_TITLE'   => 'Стадия',
        'CATEGORY_NAME' => 'Воронка',
        'TIME_HUMAN'    => 'Время в стадии',
        'SLA_HUMAN'     => 'SLA',
        'DIFF_LABEL'    => 'Среднее отклонение от SLA',
];

$usedCols = array_keys($columnTitles);

// На всякий случай — сортируем как на экране (по TIME_SEC desc)
if (!empty($items) && is_array($items)) {
    usort($items, static function ($a, $b) {
        $ta = (int)($a['TIME_SEC'] ?? 0);
        $tb = (int)($b['TIME_SEC'] ?? 0);
        return $tb <=> $ta;
    });
}
?>
    <html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
        <style>
            table{border-collapse:collapse;font-size:12px}
            th,td{border:1px solid #ddd;padding:6px;vertical-align:top}
            th{background:#f2f2f2;font-weight:bold}
            .num{mso-number-format:"0.00"}
            .int{mso-number-format:"0"}
            .text{mso-number-format:"\@"}
        </style>
    </head>
    <body>
    <table>
        <thead>
        <tr>
            <?php foreach ($usedCols as $c): ?>
                <th><?=htmlspecialcharsbx($columnTitles[$c])?></th>
            <?php endforeach; ?>
        </tr>
        </thead>
        <tbody>
        <?php
        if (!empty($items) && is_array($items)) {
            foreach ($items as $row) {
                if (!is_array($row)) {
                    continue;
                }

                echo '<tr>';

                foreach ($usedCols as $c) {
                    $val = '';

                    switch ($c) {
                        case 'ID':
                            $val = (string)($row['ID'] ?? '');
                            break;

                        case 'TIME_SEC':
                        case 'SLA_SEC':
                        case 'DIFF_SEC':
                            $v = $row[$c] ?? '';
                            if ($v === null || $v === '') {
                                $val = '';
                            } else {
                                $val = (string)((int)$v);
                            }
                            break;

                        default:
                            $val = isset($row[$c]) ? (string)$row[$c] : '';
                            break;
                    }

                    $class = 'text';
                    if ($c === 'ID' && ctype_digit($val)) {
                        $class = 'int';
                    } elseif (in_array($c, ['TIME_SEC','SLA_SEC','DIFF_SEC'], true)) {
                        // Эти поля числовые — чтобы Excel мог сортировать/фильтровать
                        $class = ($val !== '' ? 'int' : 'text');
                    }

                    echo '<td class="'.$class.'">'.htmlspecialcharsbx($val).'</td>';
                }

                echo '</tr>';
            }
        } else {
            echo '<tr><td colspan="'.count($usedCols).'" class="text">Нет данных для экспорта</td></tr>';
        }
        ?>
        </tbody>
    </table>
    </body>
    </html>
<?php
die();
