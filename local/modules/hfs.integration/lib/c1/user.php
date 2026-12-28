<?php

namespace Hfs\Integration\C1;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;

class User{
    /** @var string  */
    const MODULE_ID = 'hfs.integration';
    /** @var array */
    protected static array $api = [];
    public static array $uf = [
        'UF_USR_PERSONAL_NUM', // Табельный №
        'UF_USR_HIRING_DATE', // Дата приема на работу
        'UF_USR_WORK_COMPANY_DAYS', // Стаж в Компании (дней)
        'UF_USR_WORKING_HOURS', // График работы
        'UF_USR_WORKING_SCHEDULE', // Формат работы
        'UF_USR_WORKING_DAYS', // Рабочий режим
        'UF_USR_SYNC_DATE_1C', // Дата/Время синхронизации (используется для показа актуальности данных)
        /*'UF_USR_1771999524446',*/ // Stream
    ];
    public static string $ufVacationDays = 'UF_USR_VACATION_DAYS'; // Количество отпускных дней на текущий момент
    public static string $ufVacationDaysForYear = 'UF_USR_VACATION_DAYS_FOR_YEAR';// 'Остаток обязательного трудового отпуска'
    protected static int $reqLimit = 100;
    public function __construct()
    {
        self::$api = self::getApi();
    }
    private static function getApi(): array
    {
        return \Hfs\Integration\C1\Main::getApi();
    }

    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     */
    public static function agent($step = 0): string
    {
        $arUsers = self::getActiveUsers($step);
        if(empty($arUsers)){
            return '\Hfs\Integration\C1\User::agent(0);';
        }

        $arTabNums = [];
        $arDataBx = [];
        foreach ($arUsers as $user) {
            $arTabNums[] = $user['UF_USR_PERSONAL_NUM'];
            $arDataBx[$user['ID']] = $user;
        }

        $requestData['values'] = array_values(array_unique($arTabNums));
        $data = \Hfs\Integration\C1\Main::send($requestData);

        if(empty($data['result']['values'])){
            return '\Hfs\Integration\C1\User::agent(0);';
        }
        $arData1C = [];
        foreach ($data['result']['values'] as $item){
            $tabNum = trim($item['TabNo']);
            $arData1C[$tabNum] = $item;
        }
        $arDataBxDone = [];
        foreach ($arDataBx as $userId => $user){
            $tabNum = trim($user['UF_USR_PERSONAL_NUM']);

            if(isset($arData1C[$tabNum])){
                $result = self::update($userId, $arData1C[$tabNum]);
                if($result) {
                    $arDataBxDone[$userId] = $user;
                    unset($arDataBx[$userId]);
                }
            }
        }
        unset($arDataBxDone); // ACHTUNG!!! $arDataBxDone можно будет использовать для анализа ,если что-то пошло не так.

        if(!empty($arDataBx)) { // Case: У пользователя установлен Таб. номер, но из 1С не получили его данные.
            self::logErr($arDataBx);
        }
        $step++;
        return '\Hfs\Integration\C1\User::agent(' . $step . ');';
    }
    private static function logErr($arDataBx): void
    {
        // --- Лог ---
        $rootDir = '/local/test/logs/1c';
        $dir = $_SERVER['DOCUMENT_ROOT'] . $rootDir;

        // Проверяем, существует ли директория
        if (!is_dir($dir)) {
            // Создаем директорию, если её нет
            // mkdir(путь, права, рекурсивное создание)
            mkdir($dir, 0755, true);
        }
        foreach ($arDataBx as $userId => $user){
            $tabNum = trim($user['UF_USR_PERSONAL_NUM']);
            \Bitrix\Main\Diag\Debug::writeToFile(
                [
                    '$userId' => $userId,
                    '$tabNum' => $tabNum,
                    'FIO' => $user['NAME'] . ' ' . $user['SECOND_NAME'] . ' ' . $user['LAST_NAME'],
                ],
                'empty data from 1c:' . date('d.m.Y H:i:s'),
                "$rootDir/__debugNoData_1c_" . date('Y-m-d') . ".log"
            );
        }
    }
    public static function update($userId, $item): true
    {
        $user = new \CUser;
        $dateTime = new DateTime();
        $now = $dateTime->format('d.m.Y H:i:s');

        #Обработка целочисленного поля (Стаж в Компании (дней))? т.к. имеет спец.символы
        $UF_USR_WORK_COMPANY_DAYS = $item['TenureAtTheCompany'];
        $UF_USR_WORK_COMPANY_DAYS = str_replace("\xc2\xa0", "",$UF_USR_WORK_COMPANY_DAYS);
        $UF_USR_WORK_COMPANY_DAYS = str_replace(" ", "",$UF_USR_WORK_COMPANY_DAYS);
        $UF_USR_WORK_COMPANY_DAYS = (int)trim($UF_USR_WORK_COMPANY_DAYS);
        $fields = Array(
            'XML_ID' => $item['EmployeeGuid'],
            'UF_USR_SYNC_DATE_1C' => $now,
            #todo: после удаления из синхронизации с AD, раскомментировать
            /*'LAST_NAME' => $item['LastName'],
            'NAME' => $item['FirstName'],*/
            'SECOND_NAME' => $item['MiddleName'], //В АД нет отчество отдельным полем
            'UF_INN' => $item['IIN'],

            'UF_USR_WORK_COMPANY_DAYS' => $UF_USR_WORK_COMPANY_DAYS,
            'UF_USR_WORKING_HOURS' => $item['WorkingHours'],
            'UF_USR_WORKING_DAYS' => $item['WorkingDays'],
            'UF_USR_WORKING_SCHEDULE' => $item['WorkingSchedule'],
            'UF_USR_VACATION_DAYS' => $item['VacationDays'],
        );
        # доп. поле: Количество оставшихся обязательных дней отпуска в календарном годе (между датами приема работу)
        if(!empty($item['VacationDaysForYear']))
            $fields['UF_USR_VACATION_DAYS_FOR_YEAR'] = $item['VacationDaysForYear'];
        else
            $fields['UF_USR_VACATION_DAYS_FOR_YEAR'] = 14;

        if(!empty($item['Gender']))
            $fields['PERSONAL_GENDER'] = ($item['Gender'] == 'Женский')? 'F':'M';

        # работа с датами
        if(!empty($item['HiringDate']) && !empty($date = self::dateTransform($item['HiringDate']))) {
            $fields['UF_USR_HIRING_DATE'] = $date;
            $fields['UF_EMPLOYMENT_DATE'] = $date;
        }

        if(!empty($item['DateOfBirth']) && !empty($date = self::dateTransform($item['DateOfBirth'])))
            $fields['PERSONAL_BIRTHDAY'] = $date;

        $user->Update($userId, $fields);
        return true;
    }
    private static function dateTransform($dateStr): string|false
    {
        global $DB;
        // format: 2003-12-29T00:00:00
        $date = explode('T', $dateStr)[0];
        $date = explode('-', $date);
        $d = $date[2].'.'.$date[1].'.'.$date[0];
        if($DB->IsDate($d, "DD.MM.YYYY"))
            return $d;
        return false;
    }
    public static function get($userId): array
    {
        $user = new \CUser;
        $res = $user->GetByID($userId);
        return $res->Fetch();
    }

    /**
     * @description Отдает массив с активными пользоваттелями, у которых заполнен Таб. номер (UF_USR_PERSONAL_NUM)
     * @param int $step
     * @param bool $isGetAll
     * @return array
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    public static function getActiveUsers(int $step = 0, bool $isGetAll = false): array
    {
        $limit = self::$reqLimit;
        $offset = $step * $limit;

        $query = UserTable::query();
        $query->setSelect(['ID', 'NAME', 'SECOND_NAME', 'LAST_NAME', 'UF_USR_PERSONAL_NUM']);
        $query->addSelect('XML_ID');
        $query->addSelect('UF_INN');
        //$query->addSelect('UF_*'); // Если нужны будут все UF-поля
        if(!$isGetAll) {
            $query->setLimit($limit);
            $query->setOffset($offset);
        }

        foreach (self::$uf as $uf) {
            $query->addSelect($uf);
        }
        $query->setFilter([
                '=ACTIVE' => 'Y',
                "!UF_USR_PERSONAL_NUM"=> false,
            ]
        );
        $query->setOrder(['ID' => 'ASC']);
        return $query->fetchAll();
    }
}
