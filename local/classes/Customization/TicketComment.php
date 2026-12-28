<?php

namespace Hfs\Customization;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\SystemException;
use Bitrix\Disk\Driver;
use Bitrix\Disk\File;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Crm\Service\Container;
class TicketComment
{
    const TICKET_ENTITY_TYPE_ID = 1050;
    const DEMO_MODE = false; // Режим презентации, показывается только у админов
    public function __construct()
    {
        Loader::includeModule('crm');
        Loader::includeModule('iblock');
        Loader::includeModule('hfs.main');
        Loader::includeModule('disk');
    }

    /**
     * Инициализация на детальной форме тикета (сайд-слайдер).
     *
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    public static function Init(): void
    {
        global $USER;

        if (!$USER->IsAuthorized()) {
            return; // Иначе падает форма авторизации
        }

        // Демо-режим только для админов
        if (self::DEMO_MODE && !$USER->IsAdmin()) {
            return;
        }

        $checkUrl = \Hfs\Utils\Helper\General::checkSmartProcByUrl();
        if (!$checkUrl['success']) {
            return; // URL не Smart-process
        }

        if ($checkUrl['entityTypeId'] != self::TICKET_ENTITY_TYPE_ID) {
            return; // Это не SP "Тикеты"
        }

        // Только детальная форма
        if ($checkUrl['type'] !== 'details') {
            return;
        }

        // Работать только в сайд-слайдере
        if (!($_REQUEST['IFRAME'] == 'Y' && $_REQUEST['IFRAME_TYPE'] == 'SIDE_SLIDER')) {
            return;
        }

        $id = (int)$checkUrl['itemId'];

        $sessionId = bitrix_sessid();

        \CJSCore::Init(['ajax', 'jquery', 'file_input']);

        \Bitrix\Main\UI\Extension::load([
            'ui.dialogs.messagebox',
            'ui.forms',
            'ui.uploader',
            'main.file.input',
        ]);

        $mainFileInputHtml = self::buildFileInputHtml();
        $fileInputHtml = '<div id="mainFileInput">'.$mainFileInputHtml.'</div>';

        $categoryId = self::getTicketCategoryId($id);

        // Конфиг для JS
        $editorCfg = [
            'id'     => $id,
            'siteId' => SITE_ID,
            'sessId' => $sessionId,
            'commentId' => 'crm_scope_timeline_c_dynamic_' . self::TICKET_ENTITY_TYPE_ID . '_' . $categoryId . '__comment',
            'serviceUrl' => '/local/classes/Customization/ajax/TicketComment.php?' . bitrix_sessid_get(),
            'ownerType' => 'TICKET',
            'viewType' => 'TICKET_VIEW',
            'entityTypeId' => 1050,
            'userId' => $USER->GetID(),
            'fileInputHtml' => $fileInputHtml,
        ];


        $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

        $arJsConfig = [
            'HfsCustomizationTicketComment' => [
                'js'   => '/local/classes/Customization/js/TicketComment.js',
                'lang' => '/local/classes/Customization/lang/' . LANGUAGE_ID . '/TicketComment.php',
                'rel' => ['jquery', 'ajax'],
            ],
        ];
        foreach ($arJsConfig as $ext => $arExt) {
            \CJSCore::RegisterExt($ext, $arExt);
        }
        \CJSCore::Init(['HfsCustomizationTicketComment']);

        // Инициализация JS-класса
        $js = "<script type='text/javascript'>"
            . "BX.ready(function(){"
            . "BX.HfsCustomizationTicketComment = BX.HfsCustomizationTicketComment.create($id, $config);"
            . "});"
            . "</script>";

        Asset::getInstance()->addString($js);

    }

    private static function buildFileInputHtml(): string
    {
        global $APPLICATION;

        ob_start();
        $APPLICATION->IncludeComponent(
            'bitrix:main.file.input',
            '',
            [
                'INPUT_NAME'       => 'file',
                'MULTIPLE'         => 'N',
                'MODULE_ID'        => 'crm',
                'ALLOW_UPLOAD'     => 'A',
                'ALLOW_UPLOAD_EXT' => '',
            ],
            false,
            ['HIDE_ICONS' => 'Y']
        );
        return (string)ob_get_clean();
    }

    /**
     * Парсинг fileIds из запроса (строка "1,2" / массив / вложенные массивы)
     */
    public static function parseFileIds($raw): array
    {
        $ids = [];

        if (is_string($raw) && $raw !== '') {
            $parts = preg_split('~\s*,\s*~', $raw, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $p) $ids[] = (int)$p;
        } elseif (is_array($raw)) {
            $stack = $raw;
            array_walk_recursive($stack, function($v) use (&$ids) {
                if (is_scalar($v) && (string)$v !== '') $ids[] = (int)$v;
            });
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($v) => $v > 0)));
        return $ids;
    }

    /**
     * Возвращает 'n{disk_object_id}' по b_file id.
     * Если disk_object не существует — создаёт файл на Диске в UploadedFiles текущего пользователя.
     */
    public static function bFileIdToDiskValueByMakeFileArray(int $bFileId, int $userId): string
    {
        // если уже есть disk object по FILE_ID — вернём его (чтобы не плодить дубликаты)
        $row = \Bitrix\Disk\Internals\ObjectTable::getList([
            'select' => ['ID'],
            'filter' => [
                '=TYPE' => \Bitrix\Disk\Internals\ObjectTable::TYPE_FILE,
                '=FILE_ID' => $bFileId,
            ],
            'limit' => 1,
        ])->fetch();

        if ($row && (int)$row['ID'] > 0) {
            return 'n' . (int)$row['ID'];
        }

        $storage = Driver::getInstance()->getStorageByUserId($userId);
        if (!$storage) {
            throw new \RuntimeException('DISK_STORAGE_NOT_FOUND');
        }

        $folder = $storage->getFolderForUploadedFiles();
        if (!$folder) {
            throw new \RuntimeException('DISK_UPLOADED_FOLDER_NOT_FOUND');
        }

        $rel = \CFile::GetPath($bFileId);
        if (!$rel) {
            throw new \RuntimeException('B_FILE_PATH_EMPTY: '.$bFileId);
        }

        $abs = rtrim((string)$_SERVER['DOCUMENT_ROOT'], '/') . $rel;
        if (!is_file($abs)) {
            throw new \RuntimeException('B_FILE_PATH_NOT_FOUND: '.$abs);
        }

        $arFile = \CFile::MakeFileArray($abs);
        if (!is_array($arFile) || empty($arFile['tmp_name'])) {
            throw new \RuntimeException('MAKE_FILE_ARRAY_FAILED: '.$abs);
        }

        $fa = \CFile::GetFileArray($bFileId);
        if ($fa && !empty($fa['ORIGINAL_NAME'])) {
            $arFile['name'] = $fa['ORIGINAL_NAME'];
        }

        $diskFile = $folder->uploadFile(
            $arFile,
            [
                'NAME' => $arFile['name'],
                'CREATED_BY' => $userId,
            ],
            [],
            true
        );

        if (!($diskFile instanceof File)) {
            throw new \RuntimeException('DISK_UPLOAD_FAILED');
        }

        return 'n' . $diskFile->getId();
    }

    private static function getTicketCategoryId(int $itemId): int
    {
        if ($itemId <= 0) {
            return 0;
        }

        if (!Loader::includeModule('crm')) {
            return 0;
        }

        $factory = Container::getInstance()->getFactory(self::TICKET_ENTITY_TYPE_ID);
        if (!$factory) {
            return 0;
        }

        $item = $factory->getItem($itemId);
        if (!$item) {
            return 0;
        }

        $catId = (int)($item->getCategoryId() ?? 0);

        return $catId;
    }

}
