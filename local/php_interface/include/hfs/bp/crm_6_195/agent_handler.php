<?php
use Bitrix\Main\Loader;

/**
 * Функция-агент, выполняющая завершение бизнес-процесса.
 * Определяется один раз и подключается в init.php, чтобы быть доступной при запуске агента.
 */

if (!function_exists('BpTerminatorAgentHandler')) {
    function BpTerminatorAgentHandler(string $payload): string
    {
        if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
            require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');
        }

        // Подключаем модуль bizproc
        if (!Loader::includeModule('bizproc')) {
            AddMessage2Log('❌ Модуль bizproc не найден при выполнении агента', 'BpTerminator');
            return '';
        }

        // Распаковываем данные
        $data = json_decode(base64_decode($payload), true);
        if (empty($data['workflowId']) || empty($data['document'])) {
            AddMessage2Log("❌ Ошибка агента — неверный payload", 'BpTerminator');
            return '';
        }

        $workflowId = $data['workflowId'];
        $document   = $data['document'];
        $errors     = [];

        try {
            \CBPDocument::TerminateWorkflow($workflowId, $document, $errors, 'Terminated by agent');

            if (!empty($errors)) {
                foreach ($errors as $err) {
                    AddMessage2Log("⚠️ Ошибка завершения БП: " . print_r($err, true), 'BpTerminator');
                }
            } else {
                AddMessage2Log("✅ Бизнес-процесс завершён: {$workflowId}", 'BpTerminator');
            }
        } catch (\Throwable $e) {
            AddMessage2Log("💥 Исключение в агенте: " . $e->getMessage(), 'BpTerminator');
        }

        // Возвращаем пустую строку, чтобы агент не перезапускался
        return '';
    }
}
