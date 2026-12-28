<?php
namespace Hfs\Integration\Kafka;
class Kafka
{
    /** @var array */
    protected static array $api = [];

    public function __construct()
    {
        self::$api = self::getApi();
    }

    private static function getApi(): array
    {
        if (!empty(self::$api))
            return self::$api;

        $api = \Hfs\Integration\Kafka\Main::getApi();
        self::$api = $api;
        return $api;
    }

    /**
     * Получение сообщений из топика Kafka
     *
     * @param string $topic Название топика
     * @param int $timeout Таймаут получения сообщений в миллисекундах (по умолчанию 5000)
     * @param int $messagesCount Количество сообщений для получения (по умолчанию 10)
     * @param string $groupId ID группы потребителей (по умолчанию 'bitrix-integration')
     * @return array ['success' => bool, 'messages' => array, 'error' => string|null]
     * @throws \Exception
     */
    public function _0_getMessagesFromTopic(
        string $topic,
        int $timeout = 5000,
        int $messagesCount = 10,
        string $groupId = 'bitrix-integration'
    ): array {
        try {
            // Проверка наличия расширения
            if (!extension_loaded('rdkafka')) {
                throw new \Exception('Расширение php-rdkafka не установлено');
            }

            $api = self::getApi();

            if (empty($api['brokers']) || empty($api['username']) || empty($api['password'])) {
                throw new \Exception('Не заданы параметры подключения к Kafka');
            }

            // Создание конфигурации
            $conf = new \RdKafka\Conf();
            $conf->set('metadata.broker.list', $api['brokers']);
            $conf->set('security.protocol', $api['security_protocol'] ?? 'SASL_PLAINTEXT');
            $conf->set('sasl.mechanism', $api['sasl_mechanism'] ?? 'PLAIN');
            $conf->set('sasl.username', $api['username']);
            $conf->set('sasl.password', $api['password']);
            $conf->set('group.id', $groupId . '-' . uniqid());
            $conf->set('auto.offset.reset', 'earliest'); // начинать с самого раннего сообщения

            // Создание consumer
            $consumer = new \RdKafka\KafkaConsumer($conf);

            // Подписка на топик
            $consumer->subscribe([$topic]);

            $messages = [];
            $startTime = microtime(true);
            $timeoutSeconds = $timeout / 1000;

            // Получение сообщений
            while (count($messages) < $messagesCount) {
                // Проверка таймаута
                if ((microtime(true) - $startTime) > $timeoutSeconds) {
                    break;
                }

                $message = $consumer->consume($timeout);

                switch ($message->err) {
                    case RD_KAFKA_RESP_ERR_NO_ERROR:
                        $messages[] = [
                            'topic' => $message->topic_name,
                            'partition' => $message->partition,
                            'offset' => $message->offset,
                            'timestamp' => $message->timestamp,
                            'key' => $message->key,
                            'payload' => $message->payload,
                            'headers' => $message->headers ?? []
                        ];
                        break;

                    case RD_KAFKA_RESP_ERR__PARTITION_EOF:
                        // Достигнут конец партиции
                        break 2;

                    case RD_KAFKA_RESP_ERR__TIMED_OUT:
                        // Таймаут - выходим
                        break 2;

                    default:
                        throw new \Exception('Ошибка получения сообщения: ' . $message->errstr());
                }
            }

            return [
                'success' => true,
                'messages' => $messages,
                'count' => count($messages),
                'error' => null
            ];

        } catch (\RdKafka\Exception $e) {
            return [
                'success' => false,
                'messages' => [],
                'count' => 0,
                'error' => 'Ошибка Kafka: ' . $e->getMessage()
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'messages' => [],
                'count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }
    public function _1_getMessagesFromTopic(
        string $topic,
        int $timeout = 5000,
        int $messagesCount = 10,
        string $groupId = 'bitrix-integration'
    ): array {
        try {
            // Проверка наличия расширения
            if (!extension_loaded('rdkafka')) {
                throw new \Exception('Расширение php-rdkafka не установлено');
            }

            $api = self::getApi();

            if (empty($api['brokers']) || empty($api['username']) || empty($api['password'])) {
                throw new \Exception('Не заданы параметры подключения к Kafka');
            }

            // Создание конфигурации
            $conf = new \RdKafka\Conf();
            $conf->set('metadata.broker.list', $api['brokers']);
            $conf->set('security.protocol', $api['security_protocol'] ?? 'SASL_PLAINTEXT');
            $conf->set('sasl.mechanism', $api['sasl_mechanism'] ?? 'PLAIN');
            $conf->set('sasl.username', $api['username']);
            $conf->set('sasl.password', $api['password']);
            $conf->set('group.id', $groupId . '-' . '04');
            $conf->set('auto.offset.reset', 'earliest'); // начинать с самого раннего сообщения

            //$conf->set('enable.auto.commit', 'true');
            $conf->set('enable.auto.commit', 'false');
            // Создание consumer
            $consumer = new \RdKafka\KafkaConsumer($conf);

            // Подписка на топик
            $consumer->subscribe([$topic]);

            $messages = [];
            $startTime = microtime(true);
            $timeoutSeconds = $timeout / 1000;

            // Получение сообщений
            while (count($messages) < $messagesCount) {
                // Проверка таймаута
                if ((microtime(true) - $startTime) > $timeoutSeconds) {
                    break;
                }

                $message = $consumer->consume($timeout);

                switch ($message->err) {
                    case RD_KAFKA_RESP_ERR_NO_ERROR:
                        $messages[] = [
                            'topic' => $message->topic_name,
                            'partition' => $message->partition,
                            'offset' => $message->offset,
                            'timestamp' => $message->timestamp,
                            'key' => $message->key,
                            'payload' => $message->payload,
                            'headers' => $message->headers ?? []
                        ];
                        break;

                    case RD_KAFKA_RESP_ERR__PARTITION_EOF:
                        // Достигнут конец партиции
                        break 2;

                    case RD_KAFKA_RESP_ERR__TIMED_OUT:
                        // Таймаут - выходим
                        break 2;

                    default:
                        throw new \Exception('Ошибка получения сообщения: ' . $message->errstr());
                }
            }

            return [
                'success' => true,
                'messages' => $messages,
                'count' => count($messages),
                'error' => null
            ];

        } catch (\RdKafka\Exception $e) {
            return [
                'success' => false,
                'messages' => [],
                'count' => 0,
                'error' => 'Ошибка Kafka: ' . $e->getMessage()
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'messages' => [],
                'count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Получение сообщений из топика Kafka
     *
     * @param string $topic Название топика
     * @param int $timeout Таймаут получения сообщений в миллисекундах (по умолчанию 5000)
     * @param int $messagesCount Количество сообщений для получения (по умолчанию 10)
     * @param string $groupId ID группы потребителей (по умолчанию 'bitrix-integration')
     * @param bool $commitOffsets Коммитить оффсеты (помечать сообщения как прочитанные)
     * @return array ['success' => bool, 'messages' => array, 'error' => string|null]
     * @throws \Exception
     */
    public function getMessagesFromTopic(
        string $topic,
        int $timeout = 5000,
        int $messagesCount = 10,
        string $groupId = 'bitrix-integration',
        bool $commitOffsets = false
    ): array {
        try {
            // Проверка наличия расширения
            if (!extension_loaded('rdkafka')) {
                throw new \Exception('Расширение php-rdkafka не установлено');
            }

            $api = self::getApi();

            if (empty($api['brokers']) || empty($api['username']) || empty($api['password'])) {
                print_r($api);
                throw new \Exception('Не заданы параметры подключения к Kafka');
            }

            // Создание конфигурации
            $conf = new \RdKafka\Conf();
            $conf->set('metadata.broker.list', $api['brokers']);
            $conf->set('security.protocol', $api['security_protocol'] ?? 'SASL_PLAINTEXT');
            $conf->set('sasl.mechanism', $api['sasl_mechanism'] ?? 'PLAIN');
            $conf->set('sasl.username', $api['username']);
            $conf->set('sasl.password', $api['password']);

            // Если нужно коммитить оффсеты, используем постоянный groupId
            // Иначе создаём уникальный для каждого запроса
            if ($commitOffsets) {
                $conf->set('group.id', $groupId);
                $conf->set('enable.auto.commit', 'false'); // отключаем автокоммит, будем коммитить вручную
            } else {
                $conf->set('group.id', $groupId . '-' . uniqid());
                $conf->set('enable.auto.commit', 'true');
            }

            $conf->set('auto.offset.reset', 'earliest'); // начинать с самого раннего сообщения

            // Создание consumer
            $consumer = new \RdKafka\KafkaConsumer($conf);

            // Подписка на топик
            $consumer->subscribe([$topic]);

            $messages = [];
            $startTime = microtime(true);
            $timeoutSeconds = $timeout / 1000;
            $eofCount = 0;

            // Получение сообщений
            while (count($messages) < $messagesCount) {
                // Проверка таймаута
                if ((microtime(true) - $startTime) > $timeoutSeconds) {
                    break;
                }

                $message = $consumer->consume(1000);

                switch ($message->err) {
                    case RD_KAFKA_RESP_ERR_NO_ERROR:
                        $messages[] = [
                            'topic' => $message->topic_name,
                            'partition' => $message->partition,
                            'offset' => $message->offset,
                            'timestamp' => $message->timestamp,
                            'key' => $message->key,
                            'payload' => $message->payload,
                            'headers' => $message->headers ?? []
                        ];

                        // Помечаем сообщение как прочитанное
                        if ($commitOffsets) {
                            try {
                                // Коммитим оффсет для текущего сообщения
                                $consumer->commit($message);
                            } catch (\RdKafka\Exception $commitError) {
                                // Логируем ошибку, но продолжаем работу
                                error_log("Ошибка коммита оффсета: " . $commitError->getMessage());
                            }
                        }

                        $eofCount = 0;
                        break;

                    case RD_KAFKA_RESP_ERR__PARTITION_EOF:
                        // Достигнут конец партиции
                        $eofCount++;
                        if ($eofCount >= 3) {
                            break 2;
                        }
                        break;

                    case RD_KAFKA_RESP_ERR__TIMED_OUT:
                        // Таймаут - продолжаем, если есть время
                        break;

                    default:
                        throw new \Exception('Ошибка получения сообщения: ' . $message->errstr());
                }
            }

            // Финальный коммит всех оффсетов (если включён)
            if ($commitOffsets && count($messages) > 0) {
                try {
                    // Коммитим все обработанные оффсеты
                    $consumer->commit();
                } catch (\RdKafka\Exception $commitError) {
                    error_log("Ошибка финального коммита оффсетов: " . $commitError->getMessage());
                }
            }

            // Закрываем consumer
            $consumer->unsubscribe();
            $consumer->close();

            return [
                'success' => true,
                'messages' => $messages,
                'count' => count($messages),
                'error' => null
            ];

        } catch (\RdKafka\Exception $e) {
            return [
                'success' => false,
                'messages' => [],
                'count' => 0,
                'error' => 'Ошибка Kafka: ' . $e->getMessage()
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'messages' => [],
                'count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }
    /**
     * Получение последних сообщений из топика (чтение с конца)
     *
     * @param string $topic Название топика
     * @param int $messagesCount Количество последних сообщений (по умолчанию 10)
     * @param int $timeout Таймаут в миллисекундах (по умолчанию 5000)
     * @return array ['success' => bool, 'messages' => array, 'error' => string|null]
     * @throws \Exception
     */
    public function getLatestMessagesFromTopic(
        string $topic,
        int $messagesCount = 10,
        int $timeout = 5000
    ): array {
        try {
            if (!extension_loaded('rdkafka')) {
                throw new \Exception('Расширение php-rdkafka не установлено');
            }

            $api = self::getApi();

            if (empty($api['brokers']) || empty($api['username']) || empty($api['password'])) {
                throw new \Exception('Не заданы параметры подключения к Kafka');
            }

            // Конфигурация
            $conf = new \RdKafka\Conf();
            $conf->set('metadata.broker.list', $api['brokers']);
            $conf->set('security.protocol', $api['security_protocol'] ?? 'SASL_PLAINTEXT');
            $conf->set('sasl.mechanism', $api['sasl_mechanism'] ?? 'PLAIN');
            $conf->set('sasl.username', $api['username']);
            $conf->set('sasl.password', $api['password']);
            $conf->set('group.id', 'bitrix-latest-' . uniqid());
            // Убираем auto.offset.reset, будем устанавливать оффсет вручную
            $conf->set('enable.auto.commit', 'false'); // отключаем автокоммит

            $consumer = new \RdKafka\KafkaConsumer($conf);

            // Получаем метаданные для определения партиций
            $metadata = $consumer->getMetadata(true, null, $timeout);
            $topics = $metadata->getTopics();

            $targetTopic = null;
            foreach ($topics as $topicMeta) {
                if ($topicMeta->getTopic() === $topic) {
                    $targetTopic = $topicMeta;
                    break;
                }
            }

            if (!$targetTopic) {
                throw new \Exception("Топик '{$topic}' не найден");
            }

            $partitions = $targetTopic->getPartitions();

            // Создаём список TopicPartition для всех партиций
            $topicPartitions = [];
            foreach ($partitions as $partition) {
                $topicPartitions[] = new \RdKafka\TopicPartition(
                    $topic,
                    $partition->getId(),
                    RD_KAFKA_OFFSET_END // устанавливаем оффсет на конец
                );
            }

            // Назначаем партиции и получаем текущие оффсеты
            $consumer->assign($topicPartitions);

            // Получаем high watermark для каждой партиции
            $offsetsToSet = [];
            foreach ($topicPartitions as $tp) {
                $low = 0;
                $high = 0;
                $consumer->queryWatermarkOffsets(
                    $tp->getTopic(),
                    $tp->getPartition(),
                    $low,
                    $high,
                    $timeout
                );

                // Вычисляем оффсет: начинаем с (high - messagesCount), но не меньше 0
                $startOffset = max(0, $high - $messagesCount);
                $offsetsToSet[] = new \RdKafka\TopicPartition(
                    $tp->getTopic(),
                    $tp->getPartition(),
                    $startOffset
                );
            }

            // Устанавливаем оффсеты для чтения
            $consumer->assign($offsetsToSet);

            $messages = [];
            $startTime = microtime(true);
            $timeoutSeconds = $timeout / 1000;
            $retriesOnTimeout = 3; // количество попыток при таймауте
            $timeoutCount = 0;

            while (count($messages) < $messagesCount) {
                if ((microtime(true) - $startTime) > $timeoutSeconds) {
                    break;
                }

                $message = $consumer->consume(1000); // 1 секунда на каждую попытку

                switch ($message->err) {
                    case RD_KAFKA_RESP_ERR_NO_ERROR:
                        $messages[] = [
                            'topic' => $message->topic_name,
                            'partition' => $message->partition,
                            'offset' => $message->offset,
                            'timestamp' => $message->timestamp,
                            'key' => $message->key,
                            'payload' => $message->payload,
                            'headers' => $message->headers ?? []
                        ];
                        $timeoutCount = 0; // сбрасываем счётчик таймаутов
                        break;

                    case RD_KAFKA_RESP_ERR__PARTITION_EOF:
                        // Достигнут конец партиции - это нормально
                        break;

                    case RD_KAFKA_RESP_ERR__TIMED_OUT:
                        $timeoutCount++;
                        if ($timeoutCount >= $retriesOnTimeout) {
                            // Если было несколько таймаутов подряд - выходим
                            break 2;
                        }
                        break;

                    default:
                        throw new \Exception('Ошибка: ' . $message->errstr());
                }
            }

            // Сортируем сообщения по timestamp (по убыванию - самые новые первыми)
            usort($messages, function($a, $b) {
                return $b['timestamp'] <=> $a['timestamp'];
            });

            // Оставляем только нужное количество
            $messages = array_slice($messages, 0, $messagesCount);

            return [
                'success' => true,
                'messages' => $messages,
                'count' => count($messages),
                'error' => null
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'messages' => [],
                'count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }
    /**
     * Получение информации о топике
     *
     * @param string $topic Название топика
     * @param int $timeout Таймаут в миллисекундах (по умолчанию 5000)
     * @return array ['success' => bool, 'info' => array, 'error' => string|null]
     * @throws \Exception
     */
    public function getTopicInfo(string $topic, int $timeout = 5000): array
    {
        try {
            if (!extension_loaded('rdkafka')) {
                throw new \Exception('Расширение php-rdkafka не установлено');
            }

            $api = self::getApi();

            if (empty($api['brokers']) || empty($api['username']) || empty($api['password'])) {
                throw new \Exception('Не заданы параметры подключения к Kafka');
            }

            // Конфигурация
            $conf = new \RdKafka\Conf();
            $conf->set('metadata.broker.list', $api['brokers']);
            $conf->set('security.protocol', $api['security_protocol'] ?? 'SASL_PLAINTEXT');
            $conf->set('sasl.mechanism', $api['sasl_mechanism'] ?? 'PLAIN');
            $conf->set('sasl.username', $api['username']);
            $conf->set('sasl.password', $api['password']);

            // Создание producer для получения метаданных
            $producer = new \RdKafka\Producer($conf);
            $topicObj = $producer->newTopic($topic);

            // Получение метаданных
            $metadata = $producer->getMetadata(true, $topicObj, $timeout);

            $topicsCollection = $metadata->getTopics();
            $topicsArray = iterator_to_array($topicsCollection);

            $topicInfo = null;
            foreach ($topicsArray as $topicMetadata) {
                if ($topicMetadata->getTopic() === $topic) {
                    $partitions = [];
                    $partitionsCollection = $topicMetadata->getPartitions();

                    foreach ($partitionsCollection as $partition) {
                        $partitions[] = [
                            'id' => $partition->getId(),
                            'error' => rd_kafka_err2str($partition->getErr()),
                            'leader' => $partition->getLeader()
                        ];
                    }

                    $topicInfo = [
                        'name' => $topicMetadata->getTopic(),
                        'error' => rd_kafka_err2str($topicMetadata->getErr()),
                        'partitions_count' => count($partitions),
                        'partitions' => $partitions
                    ];
                    break;
                }
            }

            if (!$topicInfo) {
                throw new \Exception("Топик '{$topic}' не найден");
            }

            return [
                'success' => true,
                'info' => $topicInfo,
                'error' => null
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'info' => null,
                'error' => $e->getMessage()
            ];
        }
    }
}