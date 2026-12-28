<?php
$MESS['TAB_BASE_NAME'] = 'Настройки';
$MESS['TAB_BASE_TITLE'] = 'Базовые настройки модуля';
$MESS['TAB_BASE_GROUPFIELD_NAME_GENERAL'] = 'Общие настройки';
// USER_BOT
$MESS['TAB_BASE_FIELD_ENABLED_ALERT'] = '<strong>Внимание!!!</strong><br />'
    . '<strong>Bitrix24 Bot:</strong> "#USER_BOT#" <br />'
    . 'На данной странице размещать общие настройки модуля';
$MESS['TAB_BASE_FIELD_USER_BOT_ID'] = 'Bitrix24 Bot [ID]';
#Jira
$MESS['TAB_JIRA_NAME'] = 'Jira';
$MESS['TAB_JIRA_TITLE'] = 'Настройки интеграции с Jira';
$MESS['TAB_JIRA_GROUPFIELD_NAME_GENERAL'] = 'Настройки API';

$MESS['TAB_JIRA_FIELD_API_URL'] = 'URL';
$MESS['TAB_JIRA_FIELD_API_EMAIL'] = 'Email';
$MESS['TAB_JIRA_FIELD_API_TOKEN'] = 'Token';
$MESS['TAB_JIRA_FIELD_API_TOKEN_DATE_END'] = 'Срок действия токена (DD.MM.YYYY)';
$MESS['TAB_JIRA_FIELD_API_TOKEN_ALERT'] = '<strong>Внимание!!!</strong><br />Срок токена ограничен: <1 года. <br>Укажите срок действия токена (DD.MM.YYYY).'
    . '<div class="hfs-jira-access-token #WARNING#"><strong>Сообщение:</strong> #MSG#</div>';
$MESS['TAB_JIRA_FIELD_CHECK_ACCESS'] = '<strong>Внимание!!!</strong><br />Проверка доступа по API<br />'
    . '<div class="hfs-jira-access-token #WARNING#"><strong>Сообщение:</strong> #MSG#</div>';

$MESS['TAB_JIRA_GROUPFIELD_NAME_SD_BOARD'] = 'Доска: Service Desk';
$MESS['TAB_JIRA_FIELD_CRM_STAGES'] = 'Статусы CRM ("Передан в SD")';
$MESS['TAB_JIRA_FIELD_CRM_STAGES_ALERT'] = 'Укажите STAGE_ID через зпт., на которых Создается задача в Jira';
$MESS['TAB_JIRA_FIELD_SD_BOARD_ID'] = 'Board ID';
$MESS['TAB_JIRA_FIELD_SD_PROJECT_KEY'] = 'Project Key';
$MESS['TAB_JIRA_FIELD_SD_BOARD_ALERT'] = '<strong>Внимание!!!</strong><br />'
    . '<div class="hfs-test-users"><strong>Соответствие полей (Б24 - Jira):</strong> #FIELDS#</div>'
    . '<br /><strong>Соответсвие полей Битрикс24 - Jira см. Hfs\Integration\Jira\Config::getFields("sd")</strong>';

$MESS['TAB_JIRA_GROUPFIELD_NAME_TEST'] = 'Настройки тестирования';
$MESS['TAB_JIRA_FIELD_TEST_MODE'] = 'Test Mode Вкл/Выкл';
$MESS['TAB_JIRA_FIELD_TEST_USERS'] = 'ID пользователей (Б24)';
$MESS['TAB_JIRA_FIELD_TEST_USERS_ALERT'] = '<strong>Внимание!!!</strong><br />Укажите USER_ID через зпт., учавствующие в тестировании<br />'
                                        . '<div class="hfs-test-users"><strong>Установлены:</strong> #USERS#</div>';

$MESS['SUBMIT_OK'] = 'Применить';

# KAFKA
$MESS['TAB_KAFKA_NAME'] = 'Kafka';
$MESS['TAB_KAFKA_TITLE'] = 'Настройки интеграции с Kafka';
$MESS['TAB_KAFKA_GROUPFIELD_NAME_GENERAL'] = 'Настройки API';

$MESS['TAB_KAFKA_FIELD_API_HOST'] = 'Host [IP]';
$MESS['TAB_KAFKA_FIELD_API_PORT'] = 'Port';
$MESS['TAB_KAFKA_FIELD_API_LOGIN'] = 'Login';
$MESS['TAB_KAFKA_FIELD_API_PASSWORD'] = 'Password';
$MESS['TAB_KAFKA_FIELD_API_GROUP_ID'] = 'group.id<br>(ex: bitrix-integration)';
$MESS['TAB_KAFKA_FIELD_API_GROUP_ID_CANCEL'] = 'group.id (Отмена заказа)<br>(ex: bitrix-order-consumer-group-cancel)';
$MESS['TAB_KAFKA_FIELD_API_GROUP_ID_RETURN'] = 'group.id (Возврат заказа)<br>(ex: bitrix-order-consumer-group-return)';

$MESS['TAB_KAFKA_GROUPFIELD_NAME_TEST'] = 'Настройки тестирования';
$MESS['TAB_KAFKA_FIELD_TEST_MODE'] = 'Test Mode Вкл/Выкл';
$MESS['TAB_KAFKA_FIELD_API_HOST_TEST'] = 'Host<br>(Тестовый)';
$MESS['TAB_KAFKA_FIELD_API_PORT_TEST'] = 'port';
$MESS['TAB_KAFKA_FIELD_TEST_MODE_ALERT'] = '<strong>Внимание!!!</strong><br />При использовании Test Mode<br />'
    . 'Данные берутся c тестовой кафки: <strong>"#BOOTSTRAP_SERVERS_TEST#"</strong> ';

$MESS['TAB_KAFKA_GROUPFIELD_ACCESS'] = 'Проверка доступности Кафка';
$MESS['TAB_KAFKA_ACCESS_ALERT'] = '<strong>Проверка доступа Kafka</strong><br />'
    . '<strong>Socket:</strong> "#ACCESS_SOCKET#" <br />'
    . '<strong>RdKafka:</strong> "#ACCESS_RDKAFKA#" <br />'
    . '<a href="/local/modules/hfs.integration/admin/check_rdkafka.php" target="_blank">Проверить rdkafka</a>';

$MESS['TAB_KAFKA_GROUPFIELD_NAME_TICKET'] = 'Тикеты';
$MESS['TAB_KAFKA_FIELD_TICKET_ASSIGNED_BY_ID'] = 'Ответственный за тикеты из Kafka[ID]';
$MESS['TAB_KAFKA_TICKET_ALERT'] = '<strong>Параметры создаваемого тикета</strong><br />'
    . '<strong>Ответственный по умолчанию:</strong> "#ASSIGNED_BY#" <br />'
    . '<strong>Воронка:</strong> "Тикеты КЦ" <br />'
    . '<strong>Стадия:</strong> "Тикеты КЦ / Новый" <br />';

# PUSH
$MESS['TAB_PUSH_NAME'] = 'Push';
$MESS['TAB_PUSH_TITLE'] = 'Настройки интеграции с Notification Service';
$MESS['TAB_PUSH_GROUPFIELD_NAME_GENERAL'] = 'Настройки API';

$MESS['TAB_PUSH_FIELD_API_ENDPOINT'] = 'Endpoint';
$MESS['TAB_PUSH_FIELD_API_PORT'] = 'Port';
$MESS['TAB_PUSH_GROUPFIELD_NAME_TICKET'] = 'Тикеты';
$MESS['TAB_PUSH_FIELD_TICKET_TEMPLATE_1'] = 'Push [Шаблон #1]';
$MESS['TAB_PUSH_FIELD_TICKET_TEMPLATE_2'] = 'Push [Шаблон #2]';
$MESS['TAB_PUSH_FIELD_TICKET_TEMPLATE_3'] = 'Push [Шаблон #3]';

$MESS['TAB_PUSH_TICKET_ALERT'] = '<strong>Внимание!!!</strong><br />'
    .  '<div class="hfs-push-example">'
    . '1-й пуш (на 2-й день после создания обращения)<br />'
    . '2-й пуш (на 4-й день)<br />'
    . '3-й пуш (на 6-й день, при отсутствии решения)'
    . '</div>';

$MESS['TAB_PUSH_GROUPFIELD_NAME_TEST'] = 'Настройки тестирования';
$MESS['TAB_PUSH_FIELD_TEST_MODE'] = 'Test Mode Вкл/Выкл';
$MESS['TAB_PUSH_FIELD_API_ENDPOINT_TEST'] = 'Endpoint';
$MESS['TAB_PUSH_FIELD_API_IIN_TEST'] = 'ИИН';

$MESS['TAB_PUSH_TICKET_EXAMPLE'] = '<div class="hfs-push-example">'
    . '<strong>Пример BODY</strong><br />'
    . '<pre>
{
    "iin": "123456789012",
    "message": "title=Колл-центр;advertiseText=Недавно вы обращались по вопросу:...;imageHeight=0;onlyPush=true",
    "phoneNumber": "77000000000",
    "eventId": 2
}
</pre></div>';

$MESS['TAB_PUSH_GROUPFIELD_NAME_DOCS'] = 'Документация по API';
$MESS['TAB_PUSH_DOCS_ALERT'] = '<div class="hfs-module-docs">'
    . '<strong>Название сервиса: </strong>Notification Service<br />'
    . '<strong>NTS Documentation: </strong><a href="https://halykmarket.atlassian.net/wiki/spaces/DS/pages/2008350742/NTS+Documentation" target="_blank">ссылка</a><br />'
    . '<strong>Swagger: </strong><a href="https://utils.halykmarket.kz/notification-service/api/public/swagger/swagger-ui.html" target="_blank">ссылка</a><br />'
    . '</div>';


$MESS['TAB_HH_NAME'] = 'HeadHunter';
$MESS['TAB_HH_TITLE'] = 'Настройки интеграции с HeadHunter';

//$MESS['TAB_HH_AUTH_NAME_GENERAL'] = 'Авторизация';
//$MESS['TAB_HH_FIELD_API_EMAIL'] = 'Email';
//$MESS['TAB_HH_FIELD_AUTH_PASSWORD'] = 'Пароль';

$MESS['TAB_HH_GROUPFIELD_NAME_APPLICATION_HH'] = 'Зарегистрированное приложение в hh';
$MESS['TAB_HH_FIELD_API_CLIENT_ID'] = 'clientId';
$MESS['TAB_HH_FIELD_API_CLIENT_SECRET'] = 'clientSecret';

$MESS['TAB_HH_GROUPFIELD_NAME_GENERAL'] = 'Настройки API';

$MESS['TAB_HH_FIELD_API_URL'] = 'URL';

$MESS['TAB_HH_FIELD_API_ACCESS_TOKEN'] = 'access_token';
$MESS['TAB_HH_FIELD_API_TOKEN_TYPE'] = 'token_type';
$MESS['TAB_HH_FIELD_API_REFRESH_TOKEN'] = 'refresh_token';
$MESS['TAB_HH_FIELD_API_EXPIRES_IN'] = 'Срок действия токена (DD.MM.YYYY)';

$MESS['TAB_HH_GROUPFIELD_NAME_CRM'] = 'Настройки CRM';
$MESS['TAB_HH_FIELD_API_HR_VACANCY_URL'] = 'HR_VACANCY_URL';
$MESS['TAB_HH_FIELD_API_HR_CANDIDATE_URL'] = 'HR_CANDIDATE_URL';
$MESS['TAB_HH_FIELD_API_CRM_HFS_HR_CANDIDATE_DATABASE'] = 'CRM_HFS_HR_CANDIDATE_DATABASE';
$MESS['TAB_HH_FIELD_API_CRM_HFS_HR_RECRUITMENT'] = 'CRM_HFS_HR_RECRUITMENT';
$MESS['TAB_HH_FIELD_SD_BOARD_ALERT'] = '<strong>Внимание!!!</strong><br />'
    . '<label>
        1) Если отсутствуют clientId и clientSecret необходимо зарегистрировать приложение в HeadHunter (dev.hh.kz/admin).
        <br>
        2) Если отсутствуют access_token и refresh_token необходимо авторизоваться в HH, ему будет показана форма авторизации на сайте. После прохождения авторизации на сайте, пользователю будет выведена форма с запросом разрешения доступа вашего приложения к его персональным данным. 
        <br>
        3) Если срок действия токена истек необходимо обновить токен, refresh_token можно использовать только один раз. После получения новой пары access и refresh токенов, их необходимо использовать в дальнейших запросах в api и запросах на продление токена.
        <br>
    </label>';
$MESS['TAB_HH_AUTH_HH'] = 'Авторизоваться в HH';
$MESS['TAB_HH_DOC'] = 'Открыть документацию';
$MESS['TAB_HH_GROUPFIELD_NAME_ACTIVE_PAYABLE_API'] = 'Активные платные услуги';
$MESS['TAB_HH_ACCESS_ALERT'] = '<strong>Название услуги:</strong> "#HH_NAME_SERVICES#" <br />'
    . '<strong>HTTP статус:</strong> "#HH_HTTP_STATUS#" <br />'
    . '<strong>Активирован:</strong> "#HH_ACTIVATE_DATE#" <br />'
    . '<strong>Действует до:</strong> "#HH_EXPIRES_DATE#" <br />'
    . '<strong>Всего в пакете:</strong> "#HH_INITIAL#" <br />'
    . '<strong>Осталось:</strong> "#HH_ACTUAL#" <br />';

#1C
$MESS['TAB_C1_NAME'] = '1C';
$MESS['TAB_C1_TITLE'] = 'Настройки интеграции с 1C';
$MESS['TAB_C1_GROUPFIELD_NAME_GENERAL'] = 'Настройки API';

$MESS['TAB_C1_FIELD_API_URL'] = 'URL';
$MESS['TAB_C1_FIELD_API_USER'] = 'User';
$MESS['TAB_C1_FIELD_API_PWR'] = 'Password';
$MESS['TAB_C1_FIELD_CHECK_ACCESS'] = '<strong>Внимание!!!</strong><br />Проверка доступа по API<br />'
    . '<div class="hfs-jira-access-token #WARNING#"><strong>Сообщение:</strong> #MSG#</div>';