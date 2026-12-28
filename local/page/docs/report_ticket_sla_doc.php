<div class="ticket-sla-doc">
    <style>
        .ticket-sla-doc{
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, "Noto Sans", "Liberation Sans", sans-serif;
            color:#111827;
            line-height:1.55;
            max-width: 980px;
            margin: 0 auto;
            padding: 18px;
        }
        .ticket-sla-doc .hero{
            background: linear-gradient(135deg, #eff6ff 0%, #eef2ff 60%, #f5f3ff 100%);
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            padding: 18px 18px 14px;
            box-shadow: 0 8px 18px rgba(17,24,39,0.06);
            margin-bottom: 16px;
        }
        .ticket-sla-doc h1{
            font-size: 22px;
            margin: 0 0 8px;
            letter-spacing: 0.01em;
        }
        .ticket-sla-doc .muted{ color:#4b5563; margin: 0; }
        .ticket-sla-doc .grid{
            display:grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }
        @media (min-width: 880px){
            .ticket-sla-doc .grid{ grid-template-columns: 280px 1fr; align-items: start; }
            .ticket-sla-doc .toc{ position: sticky; top: 12px; }
        }

        .ticket-sla-doc .card{
            background:#fff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            padding: 14px 16px;
            box-shadow: 0 6px 14px rgba(17,24,39,0.05);
        }
        .ticket-sla-doc .toc-title{
            font-size: 13px;
            font-weight: 800;
            color:#111827;
            margin: 0 0 10px;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }
        .ticket-sla-doc .toc ul{ margin:0; padding:0 0 0 18px; }
        .ticket-sla-doc .toc li{ margin: 6px 0; }
        .ticket-sla-doc .toc a{
            color:#1d4ed8;
            text-decoration: none;
            border-bottom: 1px dashed rgba(29,78,216,0.35);
        }
        .ticket-sla-doc .toc a:hover{ border-bottom-color: rgba(29,78,216,0.85); }

        .ticket-sla-doc h2{
            font-size: 18px;
            margin: 18px 0 10px;
        }
        .ticket-sla-doc h3{
            font-size: 15px;
            margin: 14px 0 8px;
        }
        .ticket-sla-doc p{ margin: 0 0 10px; }
        .ticket-sla-doc ul, .ticket-sla-doc ol{ margin: 0 0 10px; padding-left: 18px; }
        .ticket-sla-doc li{ margin: 6px 0; }

        .ticket-sla-doc .note{
            background:#fffbeb;
            border:1px solid #f59e0b33;
            color:#92400e;
            border-radius: 14px;
            padding: 12px 12px;
            margin: 10px 0;
        }
        .ticket-sla-doc .note strong{ color:#78350f; }

        .ticket-sla-doc .danger{
            background:#fef2f2;
            border:1px solid #ef444433;
            color:#991b1b;
            border-radius: 14px;
            padding: 12px 12px;
            margin: 10px 0;
        }
        .ticket-sla-doc .danger strong{ color:#7f1d1d; }

        .ticket-sla-doc .mini-table{
            width:100%;
            border-collapse: collapse;
            margin: 10px 0 4px;
            font-size: 13px;
        }
        .ticket-sla-doc .mini-table th,
        .ticket-sla-doc .mini-table td{
            border: 1px solid #e5e7eb;
            padding: 8px 10px;
            vertical-align: top;
        }
        .ticket-sla-doc .mini-table th{
            background:#f9fafb;
            text-align:left;
            font-weight: 800;
        }

        .ticket-sla-doc .pill{
            display:inline-block;
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            border: 1px solid #e5e7eb;
            background:#f9fafb;
            color:#374151;
            white-space: nowrap;
        }
        .ticket-sla-doc .pill.good{ background:#ecfdf5; border-color:#10b98133; color:#065f46; }
        .ticket-sla-doc .pill.bad{ background:#fef2f2; border-color:#ef444433; color:#7f1d1d; }
        .ticket-sla-doc .pill.neutral{ background:#eff6ff; border-color:#3b82f633; color:#1e3a8a; }
    </style>

    <div class="hero">
        <h1>Отчёт: время тикетов в стадии (SLA)</h1>
        <p class="muted">
            Страница показывает, сколько <b>рабочего времени</b> тикеты провели в ключевых стадиях
            и есть ли <b>просрочка</b> относительно <b>SLA</b>.
        </p>
    </div>

    <div class="grid">
        <!-- TOC -->
        <div class="card toc">
            <div class="toc-title">Содержание</div>
            <ul>
                <li><a href="#what">Что это за отчёт</a></li>
                <li><a href="#changes">Важное: как определяется “Воронка” и “Ответственный”</a></li>
                <li><a href="#why">Для чего нужен</a></li>
                <li><a href="#how">Как пользоваться</a></li>
                <li><a href="#filters">Фильтры сверху</a></li>
                <li><a href="#table">Колонки таблицы</a></li>
                <li><a href="#time">Как считается “Время в стадии”</a></li>
                <li><a href="#sla">Откуда берётся SLA</a></li>
                <li><a href="#rows">Почему один тикет может быть несколько раз</a></li>
            </ul>
        </div>

        <!-- Content -->
        <div class="card">
            <h2 id="what">1) Что это за отчёт</h2>
            <p>
                Это отчёт по смарт-процессу <b>«Тикеты»</b>.
                Он показывает: <b>сколько рабочего времени</b> тикет провёл в выбранной стадии и
                <b>укладывается ли</b> в SLA.
            </p>
            <p>
                Отчёт поддерживает несколько воронок: <b>КЦ</b>, <b>B2B</b>, <b>Logistic</b>,
                <b>Бухгалтерия</b>, <b>Юристы</b>, <b>Маркетинг</b>.
            </p>

            <h2 id="changes">2) Важное: как определяется “Воронка” и “Ответственный”</h2>
            <div class="note">
                <strong>Ключевой принцип:</strong> отчёт опирается на <b>историю</b>, а не только на текущие поля тикета.
                Поэтому тикет учитывается там, <b>где он был в момент работы</b>.
            </div>

            <h3>“Воронка” в таблице</h3>
            <p>
                В колонке <b>«Воронка»</b> показывается <b>воронка на момент нахождения тикета в стадии</b>
                (берётся из истории смены стадий).
                Если тикет “переезжал” между воронками — в отчёте это отразится.
            </p>

            <h3>“Ответственный” в таблице</h3>
            <p>
                В большинстве стадий в колонке <b>«Ответственный»</b> отображается тот, кто был ответственным
                <b>в тот период</b> (по истории смены ответственного), даже если сейчас у тикета стоит другой ответственный.
            </p>
            <p>
                Для стадии <b>«Передан в SD»</b> правило особое:
                ответственность берётся по <b>SD-сотруднику</b> (из связанного списка/элемента SD), а не по обычному полю тикета.
            </p>

            <h2 id="why">3) Для чего он нужен</h2>
            <ul>
                <li>Найти тикеты, которые <b>слишком долго</b> “висят” в стадии.</li>
                <li>Понять, в каких воронках и у каких сотрудников чаще всего <b>превышается SLA</b>.</li>
                <li>Проверить конкретную стадию (например <b>«В работе»</b>) и увидеть отклонение от SLA.</li>
                <li>Отфильтровать отчёт по <b>резюме</b> (если SLA зависит от резюме).</li>
            </ul>

            <h2 id="how">4) Как пользоваться</h2>
            <ol>
                <li>Выберите фильтры сверху (если нужно): резюме, даты, воронка, стадия, ответственный.</li>
                <li>Нажмите <b>«Показать»</b>.</li>
                <li>В таблице смотрите время, SLA и отклонение.</li>
            </ol>

            <h2 id="filters">5) Фильтры сверху — что означают</h2>

            <h3>Резюме</h3>
            <p>
                Фильтр по полю тикета <b>«Резюме»</b>. Можно выбрать несколько значений.
                Это влияет на список тикетов и на возможный выбор SLA (если включено SLA по связке “Резюме + Стадия”).
            </p>

            <h3>Дата “ОТ” / Дата “ДО”</h3>
            <p>
                Период используется, чтобы <b>отобрать тикеты по дате создания</b>.
                То есть в отчёт попадают тикеты, созданные в выбранном диапазоне.
            </p>

            <div class="note">
                <strong>Важно:</strong> период дат ограничивает <b>список тикетов</b>, но само “Время в стадии”
                считается <b>по истории до текущего момента</b> (до “сейчас”), если тикет всё ещё находится в стадии.
            </div>

            <h3>Воронка</h3>
            <p>
                Фильтр по <b>воронке на момент работы</b>.
                Если тикет был в двух воронках в разные периоды — при выборе воронки увидете только те строки,
                где время относится к выбранной воронке.
            </p>

            <h3>Стадия</h3>
            <p>
                Стадии отчёта — это “логические” стадии, общие для всех воронок:
                <b>Новый</b>, <b>В работе</b>, <b>Передан в SD</b>, <b>Обработан</b>.
            </p>
            <p>
                Если выбрать конкретную стадию — будут строки только по ней.
                Если не выбирать — отчёт покажет все стадии.
            </p>

            <h3>Ответственный</h3>
            <p>
                Фильтр работает по <b>историческому ответственному</b> (кто был ответственным в период нахождения в стадии).
                Для стадии <b>«Передан в SD»</b> фильтр идёт по <b>SD-сотруднику</b>.
            </p>

            <h2 id="table">6) Таблица отчёта — что означает</h2>
            <table class="mini-table" aria-label="Колонки таблицы">
                <thead>
                <tr>
                    <th>Колонка</th>
                    <th>Что означает</th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td><b>ID</b></td>
                    <td>Номер тикета. Это ссылка — можно открыть карточку тикета.</td>
                </tr>
                <tr>
                    <td><b>Тикет</b></td>
                    <td>Название тикета.</td>
                </tr>
                <tr>
                    <td><b>Резюме</b></td>
                    <td>Значение(я) поля “Резюме” в тикете (если заполнено).</td>
                </tr>
                <tr>
                    <td><b>Ответственный</b></td>
                    <td>
                        Кто отвечал за тикет <b>в момент</b>, когда он находился в данной стадии (по истории).
                        Для стадии <b>«Передан в SD»</b> может показываться SD-сотрудник/элемент из SD-списка.
                    </td>
                </tr>
                <tr>
                    <td><b>Создан</b></td>
                    <td>Дата/время создания тикета.</td>
                </tr>
                <tr>
                    <td><b>Стадия</b></td>
                    <td>Новый / В работе / Передан в SD / Обработан.</td>
                </tr>
                <tr>
                    <td><b>Воронка</b></td>
                    <td>
                        Воронка <b>на момент нахождения тикета в стадии</b> (по истории стадий).
                        Это важно, если тикет переезжал между воронками.
                    </td>
                </tr>
                <tr>
                    <td><b>Время в стадии</b></td>
                    <td>Сколько <b>рабочего времени</b> тикет провёл в этой стадии (см. раздел ниже).</td>
                </tr>
                <tr>
                    <td><b>SLA</b></td>
                    <td>Норма времени для этой стадии (из настроек SLA). Может быть индивидуальной по резюме.</td>
                </tr>
                <tr>
                    <td><b>Отклонение от SLA</b></td>
                    <td>
                        Разница между “Время в стадии” и SLA:
                        <span class="pill bad">Просрочено</span>,
                        <span class="pill good">Запас</span>,
                        <span class="pill neutral">В срок</span>,
                        либо <span class="pill">—</span> если SLA не настроено/не найдено.
                    </td>
                </tr>
                </tbody>
            </table>

            <h2 id="time">7) Как считается «Время в стадии»</h2>
            <p>
                Время берётся из истории:
                <b>когда тикет вошёл в стадию</b> и <b>когда вышел</b>.
                Далее учитывается только то время, когда оно пересекается с периодом ответственности сотрудника.
            </p>

            <ul>
                <li>Считаются только <b>рабочие часы</b> (по настройкам рабочего дня).</li>
                <li>Не считаются <b>выходные</b> (суббота и воскресенье).</li>
                <li>Не считаются <b>праздники</b>, указанные в настройках календаря (<b>year_holidays</b>).</li>
                <li>Если тикет ещё не вышел из стадии — время считается <b>до текущего момента</b>.</li>
            </ul>

            <div class="note">
                <strong>Почему время может быть “меньше ожидаемого”:</strong><br>
                отчёт считает только рабочие часы. Ночи, выходные и праздники в расчёт не входят.
            </div>

            <h2 id="sla">8) Откуда берётся SLA</h2>
            <p>SLA подтягивается из настроек/справочников:</p>
            <ul>
                <li>
                    <b>Базовое SLA по стадии</b> — общее SLA для каждой стадии (отдельно для каждой воронки).
                </li>
                <li>
                    <b>SLA по связке “Резюме + Стадия”</b> — если у тикета заполнено резюме,
                    система пытается найти индивидуальное SLA для этого резюме и стадии.
                    Если не находит — используется базовое SLA по стадии.
                </li>
            </ul>

            <div class="danger">
                <strong>Если в колонке SLA стоит “—”</strong> — значит SLA для этой стадии не настроено или не найдено.
                В этом случае нужно сообщить администратору/аналитику, чтобы проверили справочники SLA.
            </div>

            <h2 id="rows">9) Почему один и тот же тикет может быть несколько раз</h2>
            <p>
                В отчёте <b>строка = тикет + стадия + (ответственный в период) + (воронка в период)</b>.
            </p>
            <ul>
                <li>Тикет проходит несколько стадий → будет несколько строк по разным стадиям.</li>
                <li>Тикет передавали между сотрудниками → в одной и той же стадии могут появиться строки по разным ответственным.</li>
                <li>Тикет мог “переехать” между воронками → часть времени попадёт в одну воронку, часть — в другую.</li>
                <li>Для стадии <b>«Передан в SD»</b> строка относится к SD-сотруднику (по SD-списку/связи).</li>
            </ul>
        </div>
    </div>
</div>
