<?php

namespace Hfs\Integration\Kafka;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use RdKafka as RdKafka;
class Main{
    /** @var string  */
    const MODULE_ID = 'hfs.integration';
    /** @var array */
    protected static array $api = [];
    protected static bool|null $testMode = null;

    /**
     * @throws LoaderException
     */
    public function __construct()
    {
        Loader::includeModule('crm');
        self::$api = self::getApi();
    }
    public static function getApi(): array
    {
        if(!empty(self::$api))
            return self::$api;

        $moduleId = self::MODULE_ID;
        self::$testMode = self::getTestMode();

        if(self::$testMode) {
            $host = Option::get($moduleId, 'kafka_api_host_test', '');
            $port = Option::get($moduleId, 'kafka_api_port_test', '');
        }
        else {
            $host = Option::get($moduleId, 'kafka_api_host', '');
            $port = Option::get($moduleId, 'kafka_api_port', '');
        }
        $brokers = $host . ':' . $port;
        $api = [
            'bootstrap.servers' => $brokers,
            'group.id' => Option::get($moduleId, 'kafka_api_group_id', ''),
            'auto.offset.reset' => 'earliest',  // 'earliest' - с начала, 'latest' - только новые
            'enable.auto.commit' => 'true',
            'host' => $host,
            'port' => $port,
            'brokers' => $brokers,
            'login' => Option::get($moduleId, 'kafka_api_login', ''),
            'username' => Option::get($moduleId, 'kafka_api_login', ''),
            'password' => Option::get($moduleId, 'kafka_api_password', ''),
        ];
        self::$api = $api;
        return $api;
    }
    public static function getTestMode(): bool
    {
        if(self::$testMode !==null)
            return self::$testMode;

        self::$testMode = !(Option::get(self::MODULE_ID, 'kafka_test_mode', 'N') == 'N');
        return self::$testMode;
    }

    /**
     * Проверка доступа к Kafka с аутентификацией
     *
     * @param string $brokers Список брокеров Kafka (например, 'localhost:9092')
     * @param string $username Имя пользователя для SASL аутентификации
     * @param string $password Пароль для SASL аутентификации
     * @param string $topic Топик для проверки (опционально)
     * @param int $timeout Таймаут подключения в миллисекундах (по умолчанию 5000)
     * @return array Массив с результатом проверки ['success' => bool, 'message' => string, 'metadata' => array|null]
     */
    private static function checkKafkaAccess(
        string $brokers,
        string $username,
        string $password,
        string $topic = '',
        int $timeout = 5000
    ): array {
        try {
            // Проверка наличия расширения rdkafka
            if (!extension_loaded('rdkafka')) {
                return [
                    'success' => false,
                    'message' => 'Расширение php-rdkafka не установлено',
                    'metadata' => null
                ];
            }

            // Создание конфигурации
            $conf = new RdKafka\Conf();

            // Установка брокеров
            $conf->set('metadata.broker.list', $brokers);

            // Настройка SASL аутентификации
            $conf->set('security.protocol', 'SASL_PLAINTEXT'); // или 'SASL_SSL' для SSL
            $conf->set('sasl.mechanism', 'PLAIN'); // PLAIN, SCRAM-SHA-256, SCRAM-SHA-512
            $conf->set('sasl.username', $username);
            $conf->set('sasl.password', $password);

            // Таймауты
            $conf->set('socket.timeout.ms', (string)$timeout);
            $conf->set('api.version.request.timeout.ms', (string)$timeout);

            // Создание producer для проверки подключения
            $producer = new RdKafka\Producer($conf);

            // Получение метаданных
            $metadata = $producer->getMetadata(
                $topic !== '' ? true : false,
                $topic !== '' ? $producer->newTopic($topic) : null,
                $timeout
            );

            // Проверка доступных брокеров
            $brokersCollection = $metadata->getBrokers();

            // Преобразование RdKafka\Metadata\Collection в массив
            $brokersArray = iterator_to_array($brokersCollection);

            if (empty($brokersArray)) {
                return [
                    'success' => false,
                    'message' => 'Не удалось получить список брокеров',
                    'metadata' => null
                ];
            }

            // Проверка доступности топика, если указан
            if ($topic !== '') {
                $topicsCollection = $metadata->getTopics();
                $topicsArray = iterator_to_array($topicsCollection);
                $topicFound = false;

                foreach ($topicsArray as $topicMetadata) {
                    if ($topicMetadata->getTopic() === $topic) {
                        $topicFound = true;

                        // Проверка на ошибки топика
                        if ($topicMetadata->getErr() !== RD_KAFKA_RESP_ERR_NO_ERROR) {
                            return [
                                'success' => false,
                                'message' => 'Ошибка доступа к топику: ' . rd_kafka_err2str($topicMetadata->getErr()),
                                'metadata' => null
                            ];
                        }
                        break;
                    }
                }

                if (!$topicFound) {
                    return [
                        'success' => false,
                        'message' => "Топик '{$topic}' не найден",
                        'metadata' => null
                    ];
                }
            }

            // Формирование информации о метаданных
            $metadataInfo = [
                'brokers' => [],
                'topics' => []
            ];

            // Обработка брокеров
            foreach ($brokersArray as $broker) {
                $metadataInfo['brokers'][] = [
                    'id' => $broker->getId(),
                    'host' => $broker->getHost(),
                    'port' => $broker->getPort()
                ];
            }

            // Обработка топиков
            $topicsCollection = $metadata->getTopics();
            $topicsArray = iterator_to_array($topicsCollection);

            foreach ($topicsArray as $topicItem) {
                $metadataInfo['topics'][] = [
                    'name' => $topicItem->getTopic(),
                    'partitions' => count($topicItem->getPartitions()),
                    'error' => rd_kafka_err2str($topicItem->getErr())
                ];
            }

            return [
                'success' => true,
                'message' => 'Подключение к Kafka успешно установлено',
                'metadata' => $metadataInfo
            ];

        } catch (RdKafka\Exception $e) {
            return [
                'success' => false,
                'message' => 'Ошибка Kafka: ' . $e->getMessage(),
                'metadata' => null
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => 'Общая ошибка: ' . $e->getMessage(),
                'metadata' => null
            ];
        }
    }
    /**
     * Проверяет доступность Kafka через socket соединение (без rdkafka расширения)
     *
     * @param string $host Хост Kafka брокера
     * @param int $port Порт Kafka брокера (по умолчанию 9092)
     * @param int $timeout Таймаут подключения в секундах (по умолчанию 5)
     * @return array Массив с результатами проверки ['success' => bool, 'message' => string]
     */
    private static function checkKafkaSocketConnection(string $host, int $port = 9092, int $timeout = 5): array
    {
        $result = [
            'success' => false,
            'message' => '',
            'connection_time' => null
        ];

        $startTime = microtime(true);
        $errno = 0;
        $errstr = '';

        // Пытаемся установить socket соединение
        $socket = @fsockopen($host, $port, $errno, $errstr, $timeout);

        if ($socket !== false) {
            $connectionTime = round((microtime(true) - $startTime) * 1000, 2);

            $result['success'] = true;
            $result['message'] = sprintf(
                'Успешное подключение к %s:%d (время: %s мс)',
                $host,
                $port,
                $connectionTime
            );
            $result['connection_time'] = $connectionTime;

            fclose($socket);
        } else {
            $result['message'] = sprintf(
                'Не удалось подключиться к %s:%d - %s (код: %d)',
                $host,
                $port,
                $errstr ?: 'Таймаут или недоступен хост',
                $errno
            );
        }
        return $result;
    }

    /**
     * @param false $socket
     * @return array
     */
    public static function checkAccess(bool $socket = false): array
    {
        $api = self::getApi();
        $host = $api['host'];
        $port = (int)$api['port'];
        $brokers = $host . ':' . $port;
        $userName = $api['username'];
        $password = $api['password'];
        if($socket) return self::checkKafkaSocketConnection($host, $port, 5);
        return self::checkKafkaAccess(
            brokers: $brokers,
            username: $userName,
            password: $password,
            topic: '', // опционально
        );
    }
}
