<?php
// Создайте файл для проверки: check_rdkafka.php

echo "<h2>=== Проверка rdkafka ===</h2>";

// Проверка загрузки расширения
echo "<h3>1. Проверка extension_loaded: </h3>";
echo extension_loaded('rdkafka') ? "✅ Загружено<br>" : "❌ Не загружено<br>";

// Проверка через get_loaded_extensions
echo "<h3>2. Список загруженных расширений:</h3>";
$extensions = get_loaded_extensions();
if (in_array('rdkafka', $extensions)) {
    echo "✅ rdkafka найдено в списке<br>";
} else {
    echo "❌ rdkafka не найдено<br>";
}

// Показать все расширения с 'kafka' в названии
echo "<h3>3. Расширения содержащие 'kafka':</h3>";
foreach ($extensions as $ext) {
    if (stripos($ext, 'kafka') !== false) {
        echo "   - $ext<br>";
    }
}

// Информация о PHP
echo "<h3>4. Информация о PHP:</h3>";
echo "   PHP версия: " . PHP_VERSION . "<br>";
echo "   PHP SAPI: " . PHP_SAPI . "<br>";
echo "   Конфигурационный файл: " . php_ini_loaded_file() . "<br>";

// Дополнительные ini файлы
echo "<h3>5. Дополнительные .ini файлы:</h3>";
$additional = php_ini_scanned_files();
if ($additional) {
    echo $additional . "<br>";
} else {
    echo "   Нет дополнительных файлов<br>";
}

// Проверка директории расширений
echo "<h3>6. Директория расширений:</h3>";
echo "   " . ini_get('extension_dir') . "<br>";

// Проверка наличия файла расширения
$ext_dir = ini_get('extension_dir');
$rdkafka_files = glob($ext_dir . '/*rdkafka*');
echo "<h3>7. Файлы rdkafka в директории расширений:</h3>";
if (!empty($rdkafka_files)) {
    foreach ($rdkafka_files as $file) {
        echo "   ✅ " . basename($file) . "<br>";
    }
} else {
    echo "   ❌ Файлы не найдены<br>";
}

// Вывести полный phpinfo
echo "<h3>8. Для детальной информации запустите:</h3>";
echo "   php -i | grep -i kafka<br>";
echo "   или создайте файл с phpinfo() и откройте в браузере<br>";