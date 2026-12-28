<?php
defined('B_PROLOG_INCLUDED') || die;

/**
 * ACHTUNG!!!
 * Этот скрипт подключай в PHP-коде бизнес-процесса:
 *
 * $fileName = $_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_6_195/terminate_bp_agent.php";
 * if (file_exists($fileName)) {
 *     require_once($fileName);
 * }
 */

use Bitrix\Main\Loader;

global $USER, $DB;
$DEBUGGER = false;

// Проверяем, что запущено из контекста БП
if (!isset($this) || !method_exists($this, 'WriteToTrackingService')) {
    AddMessage2Log('⚠️ terminate_bp_agent.php вызван вне контекста бизнес-процесса', 'BP_Terminate');
    return false;
}

if ($DEBUGGER) {
    $this->WriteToTrackingService('HANDLER: ' . str_replace($_SERVER['DOCUMENT_ROOT'], '', __FILE__));
}

// Загружаем модуль bizproc
try {
    Loader::includeModule('bizproc');
} catch (\Bitrix\Main\LoaderException $e) {
    $this->WriteToTrackingService('❌ Модуль bizproc не найден');
    return false;
}

// Получаем данные текущего процесса
$rootActivity = $this->GetRootActivity();
$workflowId = $this->GetWorkflowInstanceId();
$documentId = $this->GetDocumentId(); // ['crm','CCrmDocumentDynamic_1050','DYNAMIC_1050_5224']

if ($DEBUGGER) {
    $this->WriteToTrackingService('WorkflowId: ' . $workflowId);
    $this->WriteToTrackingService('DocumentId: ' . print_r($documentId, true));
}

if (empty($workflowId) || empty($documentId)) {
    $this->WriteToTrackingService('❌ Ошибка: workflowId или documentId пустой');
    return false;
}

// Создаём payload для агента
$payload = base64_encode(json_encode([
    'workflowId' => $workflowId,
    'document'   => array_values($documentId),
]));

// Агент вызовет функцию, определённую в agent_handler.php
$agentFunction = "\\BpTerminatorAgentHandler('{$payload}');";

// Через 5 минут
$delaySeconds = 300;
$nextExec = date('d.m.Y H:i:s', time() + $delaySeconds);

// Добавляем агент
$added = \CAgent::AddAgent(
    $agentFunction,
    "main",  // обязательно указываем модуль
    "N",
    0,
    "",
    "Y",
    $nextExec,
    100
);

if ($added) {
    AddMessage2Log("✅ Агент создан, запустится {$nextExec}", 'BP_Terminate');
    $this->WriteToTrackingService("✅ Агент создан, запустится {$nextExec}");
} else {
    AddMessage2Log("❌ Ошибка создания агента", 'BP_Terminate');
    $this->WriteToTrackingService("❌ Ошибка создания агента");
}

return true;
