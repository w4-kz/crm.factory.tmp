<?php
define('C_REST_CLIENT_ID','local.69c41327f37569.45099888');//Application ID prod
define('C_REST_CLIENT_SECRET','fJ0S5WMb2NQw3fLl2LonHUbVs1VWzqZZiFG7sBWHdwhYb4Zw72');//Application key prod
// or
//define('C_REST_WEB_HOOK_URL','https://rest-api.bitrix24.com/rest/1/doutwqkjxgc3mgc1/');//url on creat Webhook

define('C_REST_CURRENT_ENCODING','windows-1251');
define('C_REST_IGNORE_SSL',true);//turn off validate ssl by curl
define('C_REST_LOG_TYPE_DUMP',true); //logs save var_export for viewing convenience
define('C_REST_BLOCK_LOG',true);//turn off default logs
define('C_REST_LOGS_DIR', __DIR__ .'/logs/'); //directory path to save the log