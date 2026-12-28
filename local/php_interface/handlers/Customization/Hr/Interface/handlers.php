<?php
const CRM_9_USE_CUSTOM_SERVICES = true;
const HR_CANDIDATES_ENTITY_TYPE_ID = 1062;
if (defined('CRM_9_USE_CUSTOM_SERVICES') && CRM_9_USE_CUSTOM_SERVICES === true)
{
    $arCheckSmartProc = Hfs\Utils\Helper\General::checkSmartProcByUrlNew();

    if( $arCheckSmartProc['success']
        && $arCheckSmartProc['type'] == 'details'
        && $arCheckSmartProc['entityTypeId'] == HR_CANDIDATES_ENTITY_TYPE_ID
        && (int)$arCheckSmartProc['itemId'] >0
    ) {
        # custom:
        # 1) добавление в файл локализации своей переменной
        # 2) изменение атрибута поля в каврточке Тикета
        #
        $fileName = __DIR__ . '/include/crm_services.php';
        if (file_exists($fileName)) {
            require_once($fileName);
        }
    }
}
