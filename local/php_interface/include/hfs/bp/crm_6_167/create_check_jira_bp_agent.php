<?php
defined('B_PROLOG_INCLUDED') || die;

/**
 * ACHTUNG!!!
 * Этот скрипт подключать в PHP-коде бизнес-процесса:
 *
 * $fileName = $_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_6_167/create_check_jira_bp_agent.php";
 * if (file_exists($fileName)) {
 *     require_once($fileName);
 * }
 */

// Получаем данные текущего процесса
$rootActivity = $this->GetRootActivity();
$workflowId = $this->GetWorkflowInstanceId();
$documentId = $this->GetDocumentId();

$id = $rootActivity->GetVariable('ID');

// Агент вызовет функцию agent, в issue.php
$agentFunction = "\Hfs\Integration\Jira\Issue::agent({$id});";

// Через минуту
$nextExec = date('d.m.Y H:i:s', time() + 60);

// Добавляем агент
$added = \CAgent::AddAgent(
    $agentFunction,
    "hfs.integration",
    "N",
    60,
    "",
    "Y",
    $nextExec,
    0,
    249
);

if ($added) {
    $this->WriteToTrackingService("Агент создан, запустится {$nextExec}");
} else {
    $this->WriteToTrackingService("Ошибка создания агента");
}

return true;
