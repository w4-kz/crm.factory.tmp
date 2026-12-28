<!-- Документация для страницы отчёта. Можно вставлять прямо в контент/шаблон -->
<div class="hfs-doc">
    <style>
        .hfs-doc{
            font: 14px/1.55 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
            color:#1f2937;
            max-width: 980px;
            margin: 0 auto;
        }
        .hfs-doc *{ box-sizing:border-box; }
        .hfs-hero{
            background: linear-gradient(135deg,#eef2ff,#ecfeff);
            border:1px solid #e5e7eb;
            border-radius:16px;
            padding:18px 18px 14px;
            box-shadow: 0 10px 22px rgba(15,23,42,.06);
            margin: 10px 0 16px;
        }
        .hfs-hero h1{
            margin:0 0 6px;
            font-size: 20px;
            letter-spacing:.2px;
        }
        .hfs-hero p{ margin:0; color:#374151; }
        .hfs-grid{
            display:grid;
            grid-template-columns: 280px 1fr;
            gap:14px;
            align-items:start;
            margin: 14px 0 18px;
        }
        @media (max-width: 860px){
            .hfs-grid{ grid-template-columns:1fr; }
        }
        .hfs-card{
            border:1px solid #e5e7eb;
            border-radius:14px;
            background:#fff;
            box-shadow: 0 10px 22px rgba(15,23,42,.05);
            padding:14px;
        }
        .hfs-card h2{
            margin:0 0 10px;
            font-size:16px;
        }
        .hfs-section{ margin: 0 0 16px; }
        .hfs-section h3{
            margin: 0 0 8px;
            font-size: 15px;
            color:#111827;
        }
        .hfs-section p{ margin: 0 0 10px; color:#374151; }
        .hfs-list{ margin: 0; padding-left: 18px; color:#374151; }
        .hfs-list li{ margin: 6px 0; }
        .hfs-note{
            border-left:4px solid #3b82f6;
            background:#eff6ff;
            padding:10px 12px;
            border-radius:12px;
            color:#1f2937;
            margin: 10px 0;
        }
        .hfs-warn{
            border-left:4px solid #f59e0b;
            background:#fffbeb;
            padding:10px 12px;
            border-radius:12px;
            color:#1f2937;
            margin: 10px 0;
        }
        code, .hfs-inlinecode{
            font-family: ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,"Liberation Mono","Courier New",monospace;
            font-size: 12.5px;
            background:#f3f4f6;
            border:1px solid #e5e7eb;
            padding: 1px 6px;
            border-radius: 8px;
        }
        details{
            border:1px solid #e5e7eb;
            border-radius:14px;
            padding:10px 12px;
            background:#fff;
            margin: 10px 0;
            box-shadow: 0 10px 22px rgba(15,23,42,.04);
        }
        summary{
            cursor:pointer;
            font-weight:700;
            color:#111827;
            outline:none;
        }
        .hfs-footer{
            margin-top: 18px;
            border-top:1px dashed #e5e7eb;
            padding-top: 12px;
            color:#6b7280;
            font-size:12.5px;
        }
    </style>

    <div class="hfs-hero">
        <h1>Отчёт по тикетам: время обработки по стадиям</h1>
        <p>
            Страница показывает, сколько времени тикеты проводят в разных статусах, у кого и где они задерживаются,
            и даёт возможность быстро посмотреть историю конкретного тикета и выгрузить данные в Excel.
        </p>
    </div>

    <div class="hfs-grid">
        <div class="hfs-card">
            <div id="what" class="hfs-section">
                <h2>Что это за отчёт</h2>
                <p>
                    Это отчёт, который собирает тикеты за выбранный период и считает,
                    сколько времени они находились в каждом статусе. Данные выводятся по ответственным сотрудникам,
                    а дальше можно “провалиться” до списка тикетов и истории каждого тикета.
                </p>
                <div class="hfs-note">
                    Отчёт использует историю смены стадий (Highload-блок "Журнал событий для отчетов").
                </div>
            </div>

            <div id="stages" class="hfs-section">
                <h3>Какие стадии отображаются</h3>
                <p>
                    В разных воронках технические коды стадий отличаются, но одинаковые по смыслу стадии объединяются в общие колонки.
                </p>
                <ul class="hfs-list">
                    <li><b>Новый</b></li>
                    <li><b>В работе</b></li>
                    <li><b>On Hold</b></li>
                    <li><b>Передан в SD</b></li>
                    <li><b>Обработан</b></li>
                    <li><b>Закрыто</b></li>
                    <li><b>Отменен</b></li>
                </ul>
            </div>

            <div id="filters" class="hfs-section">
                <h3>Фильтры на странице</h3>
                <p>Сверху доступны фильтры, которые ограничивают выборку тикетов.</p>

                <ul class="hfs-list">
                    <li>
                        <b>Резюме</b> — это поле тикета.
                        Можно выбрать одно или несколько значений (справочник).
                    </li>
                    <li>
                        <b>Дата “От / До”</b> — отбор идёт по <b>дате создания тикета</b>.
                    </li>
                    <li>
                        <b>Ответственный</b> — можно выбрать сотрудника, чтобы показывать только его тикеты.
                    </li>
                    <li>
                        <b>Воронка</b> — можно смотреть КЦ / B2B / Logistic или все сразу.
                    </li>
                </ul>

                <div class="hfs-warn">
                    Если выбрать даты, отчёт покажет тикеты, <b>созданные</b> в этот период.
                    История стадий считается для этих тикетов (даже если смены стадий были позже).
                </div>
            </div>

            <div id="main" class="hfs-section">
                <h3>Как читать основную таблицу</h3>
                <p>
                    Таблица построена по принципу: <b>строка = ответственный</b>, <b>колонка = стадия</b>.
                    В каждой ячейке стадии вы увидите две строки:
                </p>

                <ul class="hfs-list">
                    <li>
                        <b>Время</b>:
                        <ul class="hfs-list">
                            <li>
                                Для стадий <b>Новый / В работе / On Hold / Передан в SD / Обработан</b>
                                отображается <b>среднее время</b> (по тикетам, которые заходили в эту стадию).
                            </li>
                            <li>
                                Для стадий <b>Закрыто</b> и <b>Отменен</b> отображается <b>суммарное время</b>.
                            </li>
                        </ul>
                    </li>
                    <li>
                        <b>Количество</b> (строка под горизонтальной линией) — сколько тикетов <b>сейчас</b> находится в этой стадии
                        (определяется по последней записи истории тикета).
                    </li>
                </ul>
            </div>

            <div id="details" class="hfs-section">
                <h3>Детали по стадии (клик по ячейке)</h3>
                <p>
                    Если нажать на любую ячейку стадии в основной таблице, откроется блок “Детали по стадии”.
                    Там появляется список тикетов, которые дают время в этой стадии, и можно открыть историю каждого тикета.
                </p>
                <ul class="hfs-list">
                    <li>ID тикета</li>
                    <li>Название тикета (ссылка на карточку)</li>
                    <li>Текущая стадия</li>
                    <li>Время тикета в выбранной стадии</li>
                    <li>Кнопка “История тикета”</li>
                </ul>
            </div>

            <div id="history" class="hfs-section">
                <h3>История тикета</h3>
                <p>
                    Кнопка “История тикета” открывает подробную таблицу переходов по стадиям.
                    Она нужна, чтобы увидеть, <b>когда</b> тикет вошёл в статус, <b>когда</b> вышел, сколько времени там пробыл.
                </p>

                <div class="hfs-note">
                    На странице история выводится только по “рабочим” статусам:
                    <b>Новый</b>, <b>В работе</b>, <b>On Hold</b>, <b>Обработан</b>.
                </div>

                <p>В истории показываются колонки:</p>
                <ul class="hfs-list">
                    <li>ID тикета</li>
                    <li>Резюме</li>
                    <li>Статус</li>
                    <li>Исполнитель</li>
                    <li>Воронка</li>
                    <li>Отдел</li>
                    <li>Время входа</li>
                    <li>Время выхода</li>
                    <li>Время в статусе</li>
                    <li>Группа по времени (например: &lt;1 час, &lt;3 часов, &lt;8 часов, &lt;24 часов, ≥24 часов)</li>
                </ul>
            </div>

            <div id="source" class="hfs-section">
                <h3>Откуда берутся “время” и “исполнитель”</h3>
                <p>
                    Время считается по журналу истории смены стадий (Highload-блок "Журнал событий для отчетов").
                    Отчёт берёт записи по тикету и полю <span class="hfs-inlinecode">STAGE_ID</span> и считает разницу между временем входа и выхода.
                </p>

                <ul class="hfs-list">
                    <li><span class="hfs-inlinecode">UF_DATE_FROM</span> — когда тикет вошёл в стадию</li>
                    <li><span class="hfs-inlinecode">UF_DATE_TO</span> — когда вышел (если пусто — значит ещё там, берётся текущее время)</li>
                    <li><span class="hfs-inlinecode">UF_VALUE_FROM</span> / <span class="hfs-inlinecode">UF_VALUE_TO</span> — откуда / куда был переход</li>
                    <li><span class="hfs-inlinecode">UF_CHANGED_BY_ID</span> — кто изменил стадию</li>
                </ul>

                <p>
                    По <span class="hfs-inlinecode">UF_CHANGED_BY_ID</span> отчёт подтягивает ФИО пользователя и его отдел (из <span class="hfs-inlinecode">UF_DEPARTMENT</span>).
                </p>

                <div class="hfs-note">
                    Если по тикету нет записей истории стадий, его “время по стадиям” посчитать невозможно — такой тикет в отчёте не участвует.
                </div>
            </div>

            <div id="export" class="hfs-section">
                <h3>Экспорт в Excel (.XLS)</h3>
                <p>
                    Кнопка “Экспорт истории в .XLS” выгружает данные отчёта в файл.
                    Во время формирования показывается экран загрузки “Формируем Excel…”.
                </p>
                <ul class="hfs-list">
                    <li>Если данных нет — появляется сообщение “Нет данных для экспорта”.</li>
                    <li>После начала скачивания оверлей автоматически исчезает.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
