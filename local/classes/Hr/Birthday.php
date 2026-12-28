<?php
namespace Hfs\Hr;

use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
class Birthday {

    private static int $botBitrixId = 249;

    /**
     * @throws LoaderException
     */
    public static function agent($res = false): string
    {
        if(!$res)
        {
            #todo: добавить обработку ошибки
            return '\Hfs\Hr\Birthday::agent(false);';
        }
        $result = self::createBlog();
        if($result)
            return '\Hfs\Hr\Birthday::agent(true);';
        else
            return '\Hfs\Hr\Birthday::agent(false);';
    }
    /**
     * @return bool
     * @throws LoaderException
     */
    private static function createBlog(): bool
    {
        if( !Loader::includeModule("blog")
            || !Loader::includeModule("socialnetwork")
            || !Loader::includeModule("fileman"))
            return false;

        $botBitrix = self::$botBitrixId;
        \CMedialib::Init();

        //Массив пользователей с др
        $arFilter = Array
        (
            "ACTIVE" => 'Y',
            "PERSONAL_BIRTHDAY_DATE" => date("m-d", time())
        );

        $order = array('sort' => 'asc');
        $tmp = 'sort';

        $mUsers = [];
        $fUsers = [];

        $rsUsers = \CUser::GetList($order, $tmp, $arFilter);
        $arUsers = [];
        while($arUser = $rsUsers->Fetch())
        {
            if ($arUser['PERSONAL_GENDER']=='M'){
                $mUsers[$arUser['ID']]=$arUser['LAST_NAME'].' '.$arUser['NAME'];
            }elseif ($arUser['PERSONAL_GENDER']=='F'){
                $fUsers[$arUser['ID']]=$arUser['LAST_NAME'].' '.$arUser['NAME'];
            }
            $arUsers[$arUser['ID']]=$arUser['LAST_NAME'].' '.$arUser['NAME'];
        }
        if(!empty($arUsers))
        {
            $userLinks = '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt] Поздравляем';
            $i = 0;
            foreach ($arUsers as $id => $name)
            {
                $userLink = ' [URL=/company/personal/user/' . $id . '/]'
                    . ' '. $name
                    . '[/URL]';
                if($i == 0)
                    $userLinks .= $userLink;
                else
                    $userLinks .= ', ' . $userLink;

                $i++;
            }
            $userLinks .= ' с днем рождения![/SIZE][/FONT][/LEFT]';

            $arPicture = \CMedialibItem::GetList(array('arCollections' => array("0" => 4)));
            $allPATH = [];
            foreach($arPicture as $picture)
            {
                $allPATH[]=$picture['PATH'];
            }
            $key=array_rand($allPATH,1);
            $path=$allPATH[$key];
            $wish = array(
                '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                .$userLinks
                .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]С уважением,[/SIZE][/FONT][/LEFT]'
                .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]Управление Human Resources.[/SIZE][/FONT][/LEFT]'
                .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                .'[LEFT][img]'.$path.'[/img][/LEFT]'
            );

            $text_key = array_rand($wish, 1);

            $arBlog = \CBlog::GetByOwnerID($botBitrix);
            $arFields= array(
                "TITLE" => " ",
                "DETAIL_TEXT" =>$wish[$text_key],
                "DATE_PUBLISH" => date('d.m.Y H:i:s'),
                "PUBLISH_STATUS" => "P",
                "CATEGORY_ID" => "",
                "URL" => "u1465-blog-s1",
                "PERMS_POST" => Array(),
                "PERMS_COMMENT" => Array (),
                "SOCNET_RIGHTS" => Array
                (
                    "UA", "G2"
                ),
                "=DATE_CREATE" => "now()",
                "AUTHOR_ID" => $botBitrix,
                "BLOG_ID" => $arBlog['ID'],
            );
            $newID= \CBlogPost::Add($arFields);
            $arFields["ID"] = $newID;
            $arParamsNotify = Array(
                "bSoNet" => true,
                "UserID" => $botBitrix,
                "user_id" => $botBitrix,
            );
            \CBlogPost::Notify($arFields, array(), $arParamsNotify);
        }
        return true;
    }
    /**
     * @description Оставил метод от Макуш Б.
     * @return bool
     */
    private static function createBlogOld(): bool
    {
        $botBitrix = 249;

        //Массив пользователей с др
        $arFilter = Array
        (
            "ACTIVE" => 'Y',
            "PERSONAL_BIRTHDAY_DATE" => date("m-d", time())
        );

        $order = array('sort' => 'asc');
        $tmp = 'sort';

        $mUsers = [];
        $fUsers = [];

        $rsUsers = \CUser::GetList($order, $tmp,$arFilter);

        while($arUser = $rsUsers->Fetch())
        {
            if ($arUser['PERSONAL_GENDER']=='M'){
                $mUsers[$arUser['ID']]=$arUser['LAST_NAME'].' '.$arUser['NAME'].' '.$arUser['SECOND_NAME'];
            }elseif ($arUser['PERSONAL_GENDER']=='F'){
                $fUsers[$arUser['ID']]=$arUser['LAST_NAME'].' '.$arUser['NAME'].' '.$arUser['SECOND_NAME'];
            }
        }

        // Cоздание поста мужчин
        if ($mUsers){
            foreach ($mUsers as $id => $m){
                $arPicture = \CMedialibItem::GetList(array('arCollections' => array("0" => 4)));
                foreach($arPicture as $picture)
                {
                    $allPATH[]=$picture['PATH'];
                }
                $key=array_rand($allPATH,1);
                $path=$allPATH[$key];

                $wish = array(
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Уважаемый [URL=/company/personal/user/' . $id . '/]'.$m.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]поздравляем с днем рождения![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Желаем здоровья, успехов во всех начинаниях, роста в профессиональной сфере, счастья и уюта в доме!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]Коллектив ТОО «Halyk Finservice»[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$path.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Уважаемый [URL=/company/personal/user/' . $id . '/]'.$m.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]поздравляем с днем рождения![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Желаем иметь все блага жизни, успехов во всех начинаниях, исполнения самых дерзких желаний, счастья, мира, добра и процветания!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]Коллектив ТОО «Halyk Finservice»[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$path.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Уважаемый [URL=/company/personal/user/' . $id . '/]'.$m.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]поздравляем с днем рождения![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Желаем здоровья, благополучия, достатка, счастья и удачи. Пусть каждый Ваш день позволяет реализовывать задуманные планы, пусть каждое Ваше стремление приводит к несомненному успеху и процветанию.'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]Коллектив ТОО «Halyk Finservice»[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$path.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Құрметті [URL=/company/personal/user/' . $id . '/]'.$m.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]туған күніңізбен құттықтаймыз![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Сіздерге ұзақ өмір, зор денсаулық, отбасына амандық, баянды бақыт, жемісті жұмыс пен құт-береке тілейміз!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]"ҚМГ-Құмкөл" ЖШС ұжымы[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$path.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Құрметті [URL=/company/personal/user/' . $id . '/]'.$m.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]туған күніңізбен құттықтаймыз![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Бірінші бақыт – денсаулық, екінші бақыт – ақ жаулық, үшінші бақыт – он саулық тілейміз!Барлық арман-тілектеріңіз, мақсаттарыңыз, орындалсын!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]"ҚМГ-Құмкөл" ЖШС ұжымы[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$path.'[/img][/LEFT]',
                );

                $text_key = array_rand($wish, 1);

                $arBlog = \CBlog::GetByOwnerID($botBitrix);
                $arFields= array(
                    "TITLE" => " ",
                    "DETAIL_TEXT" =>$wish[$text_key],
                    "DATE_PUBLISH" => date('d.m.Y H:i:s'),
                    "PUBLISH_STATUS" => "P",
                    "CATEGORY_ID" => "",
                    "URL" => "u1465-blog-s1",
                    "PERMS_POST" => Array(),
                    "PERMS_COMMENT" => Array (),
                    "SOCNET_RIGHTS" => Array
                    (
                        "UA", "G2"
                    ),
                    "=DATE_CREATE" => "now()",
                    "AUTHOR_ID" => $botBitrix,
                    "BLOG_ID" => $arBlog['ID'],
                );
                $newID= \CBlogPost::Add($arFields);
                $arFields["ID"] = $newID;
                $arParamsNotify = Array(
                    "bSoNet" => true,
                    "UserID" => $botBitrix,
                    "user_id" => $botBitrix,
                );
                \CBlogPost::Notify($arFields, array(), $arParamsNotify);
            }

        }
        //Создание поста женщин
        if ($fUsers){
            foreach ($fUsers as $id => $f){
                $arPictures = \CMedialibItem::GetList(array('arCollections' => array("0" => 4)));
                foreach($arPictures as $picture)
                {
                    $allPATHs[]=$picture['PATH'];
                }
                $key=array_rand($allPATHs,1);
                $paths=$allPATHs[$key];
                $wishe = array(
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Уважаемая [URL=/company/personal/user/' . $id . '/]'.$f.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]поздравляем с днем рождения![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Желаем здоровья, успехов во всех начинаниях, роста в профессиональной сфере, счастья и уюта в доме!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]Коллектив ТОО «Halyk Finservice»[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$paths.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Уважаемая [URL=/company/personal/user/' . $id . '/]'.$f.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]поздравляем с днем рождения![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Желаем иметь все блага жизни, успехов во всех начинаниях, исполнения самых дерзких желаний, счастья, мира, добра и процветания!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]Коллектив ТОО «Halyk Finservice»[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$paths.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Уважаемая [URL=/company/personal/user/' . $id . '/]'.$f.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]поздравляем с днем рождения![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Желаем здоровья, благополучия, достатка, счастья и удачи. Пусть каждый Ваш день позволяет реализовывать задуманные планы, пусть каждое Ваше стремление приводит к несомненному успеху и процветанию.'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]Коллектив ТОО «Halyk Finservice»[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$paths.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Құрметті [URL=/company/personal/user/' . $id . '/]'.$f.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]туған күніңізбен құттықтаймыз![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Сіздерге ұзақ өмір, зор денсаулық, отбасына амандық, баянды бақыт, жемісті жұмыс пен құт-береке тілейміз!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]"ҚМГ-Құмкөл" ЖШС ұжымы[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$paths.'[/img][/LEFT]',
                    '[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]'.'Құрметті [URL=/company/personal/user/' . $id . '/]'.$f.'[/URL],'.'[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]туған күніңізбен құттықтаймыз![/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt]'.'Бірінші бақыт – денсаулық, екінші бақыт – ақ жаулық, үшінші бақыт – он саулық тілейміз!Барлық арман-тілектеріңіз, мақсаттарыңыз, орындалсын!'.'[/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][B]"ҚМГ-Құмкөл" ЖШС ұжымы[/B][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][FONT=Tahoma, Geneva][SIZE=12pt][/SIZE][/FONT][/LEFT]'
                    .'[LEFT][img]'.$paths.'[/img][/LEFT]',
                );
                $text_key = array_rand($wishe, 1);

                $arBlog = \CBlog::GetByOwnerID($botBitrix);
                $arFields= array(
                    "TITLE" => " ",
                    "DETAIL_TEXT" =>$wishe[$text_key],
                    "DATE_PUBLISH" => date('d.m.Y H:i:s'),
                    "PUBLISH_STATUS" => "P",
                    "CATEGORY_ID" => "",
                    "URL" => "u1465-blog-s1",
                    "PERMS_POST" => Array(),
                    "PERMS_COMMENT" => Array (),
                    "SOCNET_RIGHTS" => Array
                    (
                        "UA", "G2"
                    ),
                    "=DATE_CREATE" => "now()",
                    "AUTHOR_ID" => $botBitrix,
                    "BLOG_ID" => $arBlog['ID'],
                );
                $newID= \CBlogPost::Add($arFields);
                $arFields["ID"] = $newID;
                $arParamsNotify = Array(
                    "bSoNet" => true,
                    "UserID" => $botBitrix,
                    "user_id" => $botBitrix,
                );
                \CBlogPost::Notify($arFields, array(), $arParamsNotify);
            }

        }
        return true;
    }
}
