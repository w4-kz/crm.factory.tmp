<?php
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

$request     = Context::getCurrent()->getRequest();
$itemsJson   = (string)$request->getPost('items');
$filename    = trim((string)$request->getPost('filename'));
$downloadToken = (string)$request->getPost('download_token');
if ($filename === '') { $filename = 'Тикеты: Отчет Время первой реакции.xls'; }

$items = [];
if ($itemsJson !== '') {
    try { $items = Json::decode($itemsJson); } catch (\Throwable $e) { $items = []; }
}

// Чистим буферы и перезапускаем
while (ob_get_level()) { ob_end_clean(); }
global $APPLICATION;
$APPLICATION->RestartBuffer();

if ($downloadToken !== '') {
    setcookie('downloadToken', $downloadToken, 0, '/', '', false, false);
}

header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
header('Content-Disposition: attachment; filename="'.basename($filename).'"; filename*=UTF-8\'\''.rawurlencode($filename));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: public');
echo "\xEF\xBB\xBF"; // BOM

// Фиксированный порядок групп
$groupsOrder = ['<05H','<1H','<3H','<5H','<8H','<12H','<18H','<24H','>24H'];

// *** ТОЛЬКО ЭТИ КОЛОНКИ И В ЭТОМ ПОРЯДКЕ ***
$columnTitles = [
    //'GROUP'                          => 'Интервал',
    'ID'                             => 'ID тикета',
    'RESUME'                         => 'Название тикета (резюме)',
    'CREATED_TIME'                   => 'Дата создания',
    'FIRST_TOUCH_DATE'               => 'Дата 1-й реакции',
    'FIRST_TOUCH_DIF.M'              => 'Время (мин.)',
    'FIRST_TOUCH_USER.FULL_NAME'     => 'Пользователь',
    'FIRST_TOUCH_USER.WORK_POSITION' => 'Должность',
    'FLOAT_DAYS'                     => 'Группа по времени первой реакции',
    'CATEGORY_NAME'                  => 'Воронка',
];
// Жёстко используем только эти поля
$usedCols = array_keys($columnTitles);
?>
    <html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
        <style>
            table{border-collapse:collapse;font-size:12px}
            th,td{border:1px solid #ddd;padding:6px}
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
            foreach ($groupsOrder as $groupKey) {
                if (empty($items[$groupKey]) || !is_array($items[$groupKey])) { continue; }
                foreach ($items[$groupKey] as $row) {
                    echo '<tr>';
                    foreach ($usedCols as $c) {
                        $val = '';
                        switch ($c) {
//                            case 'GROUP':
//                                $val = (string)$groupKey;
//                                break;

                            case 'FIRST_TOUCH_USER.FULL_NAME':
                                $fn = (string)($row['FIRST_TOUCH_USER']['FULL_NAME'] ?? '');
                                if ($fn === '') {
                                    $name = trim((string)($row['FIRST_TOUCH_USER']['NAME'] ?? ''));
                                    $ln   = trim((string)($row['FIRST_TOUCH_USER']['LAST_NAME'] ?? ''));
                                    $fn   = trim($name.' '.$ln);
                                }
                                $val = $fn;
                                break;

                            case 'FIRST_TOUCH_USER.WORK_POSITION':
                                $val = (string)($row['FIRST_TOUCH_USER']['WORK_POSITION'] ?? '');
                                break;

                            case 'FIRST_TOUCH_DIF.M':
                                $minutesVal = $row['FIRST_TOUCH_DIF']['M'] ?? '';
                                $val = $minutesVal !== '' ? ($minutesVal . ' мин.') : '';
                                break;

                            default:
                                $val = isset($row[$c]) ? (string)$row[$c] : '';
                                break;
                        }

                        // Небольшая типизация для Excel
                        $class = 'text';
                        if ($c === 'ID' && ctype_digit((string)$val)) { $class = 'int'; }

                        echo '<td class="'.$class.'">'.htmlspecialcharsbx($val).'</td>';
                    }
                    echo '</tr>';
                }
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
