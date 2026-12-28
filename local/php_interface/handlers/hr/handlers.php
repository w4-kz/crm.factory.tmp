<?php if ( !defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true ) die();

$eventManager = \Bitrix\Main\EventManager::getInstance();
$eventManager->addEventHandler("main", "OnEpilog", [ "Hfs\\Hr\\Widget", "Init" ], 100);
$eventManager->addEventHandler("main", "OnEpilog", [ "Hfs\\Hr\\IntegrationHh", "Init" ], 100);
$eventManager->addEventHandler("main", "OnEpilog", [ "Hfs\\Hr\\Comment", "Init" ], 100);