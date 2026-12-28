<div class="hfs-doc">
    <style>
        .hfs-doc{
            --bg:#ffffff; --text:#111827; --muted:#6b7280; --line:#e5e7eb;
            --brand:#2563eb; --brand2:#1d4ed8; --ok:#16a34a; --warn:#f59e0b;
            --card:#f9fafb;
            font: 14px/1.6 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
            color: var(--text);
            max-width: 980px;
            margin: 0 auto;
            padding: 16px;
        }
        .hfs-doc a{ color: var(--brand2); text-decoration: none; }
        .hfs-doc a:hover{ text-decoration: underline; }
        .hfs-hero{
            background: linear-gradient(135deg, rgba(37,99,235,.10), rgba(29,78,216,.06));
            border: 1px solid rgba(37,99,235,.18);
            border-radius: 16px;
            padding: 18px 18px 16px;
            box-shadow: 0 10px 24px rgba(17,24,39,.06);
        }
        .hfs-hero h1{
            margin: 0 0 6px;
            font-size: 22px;
            line-height: 1.25;
            letter-spacing: .2px;
        }
        .hfs-hero p{ margin: 0; color: var(--muted); }
        .hfs-grid{
            display: grid;
            grid-template-columns: 1fr 280px;
            gap: 16px;
            margin-top: 14px;
        }
        @media (max-width: 900px){
            .hfs-grid{ grid-template-columns: 1fr; }
        }
        .hfs-card{
            background: var(--bg);
            border: 1px solid var(--line);
            border-radius: 16px;
            overflow: hidden;
        }
        .hfs-card__hd{
            padding: 12px 14px;
            background: var(--card);
            border-bottom: 1px solid var(--line);
            font-weight: 650;
            letter-spacing: .2px;
        }
        .hfs-card__bd{ padding: 14px; }
        .hfs-toc{
            position: sticky;
            top: 12px;
        }
        .hfs-toc ul{ list-style: none; padding: 0; margin: 0; }
        .hfs-toc li{ margin: 8px 0; }
        .hfs-toc a{
            display: block;
            padding: 8px 10px;
            border-radius: 10px;
            border: 1px solid transparent;
            color: var(--text);
            background: transparent;
        }
        .hfs-toc a:hover{
            background: rgba(37,99,235,.06);
            border-color: rgba(37,99,235,.14);
            text-decoration: none;
        }
        .hfs-section{
            padding: 14px;
            border-bottom: 1px solid var(--line);
        }
        .hfs-section:last-child{ border-bottom: none; }
        .hfs-section h2{
            margin: 0 0 10px;
            font-size: 16px;
            letter-spacing: .15px;
        }
        .hfs-section p{ margin: 8px 0; }
        .hfs-section ul{ margin: 8px 0 0; padding-left: 18px; }
        .hfs-badges{ display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
        .hfs-badge{
            display: inline-flex; align-items: center; gap: 8px;
            padding: 6px 10px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: #fff;
            font-size: 12px;
            color: var(--text);
            white-space: nowrap;
        }
        .hfs-callout{
            margin-top: 10px;
            border-radius: 14px;
            border: 1px solid rgba(245,158,11,.25);
            background: rgba(245,158,11,.08);
            padding: 10px 12px;
        }
        .hfs-callout b{ font-weight: 700; }
        .hfs-note{
            margin-top: 10px;
            border-radius: 14px;
            border: 1px solid rgba(22,163,74,.20);
            background: rgba(22,163,74,.08);
            padding: 10px 12px;
        }
        .hfs-mini{
            font-size: 12px;
            color: var(--muted);
        }
        .hfs-kv{
            display: grid;
            grid-template-columns: 190px 1fr;
            gap: 8px 12px;
            margin-top: 10px;
        }
        @media (max-width: 520px){
            .hfs-kv{ grid-template-columns: 1fr; }
        }
        .hfs-k{ color: var(--muted); }
        .hfs-v{ font-weight: 600; }
        .hfs-code{
            font-family: ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;
            font-size: 12px;
            background: #0b1020;
            color: #e5e7eb;
            padding: 10px 12px;
            border-radius: 12px;
            overflow: auto;
            margin: 10px 0 0;
        }
        .hfs-footer{
            margin-top: 12px;
            color: var(--muted);
            font-size: 12px;
            text-align: center;
        }
    </style>

    <div class="hfs-hero">
        <h1>Отчёт «Тикеты: сроки закрытия»</h1>
        <p>
            Страница показывает, за какое время закрываются тикеты: сколько закрыли быстро, сколько — долго,
            и в каких диапазонах времени закрытия тикетов больше всего.
        </p>

        <div class="hfs-badges" aria-label="Ключевые признаки отчёта">
            <span class="hfs-badge"> Только закрытые (SUCCESS)</span>
            <span class="hfs-badge"> Поле «Дата/Время решения тикета»</span>
            <span class="hfs-badge"> Если «Дата/Время решения тикета» пустая — тикет не попадёт</span>
        </div>
    </div>

    <div class="hfs-grid">
        <div class="hfs-card" role="main" aria-label="Документация">
            <div class="hfs-section" id="what">
                <h2>1) Что это за страница</h2>
                <p>
                    Это отчёт по <b>уже закрытым тикетам</b>.
                </p>
            </div>

            <div class="hfs-section" id="scope">
                <h2>2) Какие тикеты попадают в отчёт</h2>
                <p>В отчёт попадают только тикеты из трёх воронок:</p>
                <ul>
                    <li><b>Контакт Центр</b></li>
                    <li><b>B2B</b></li>
                    <li><b>Logistic</b></li>
                </ul>

                <p>И только тикеты в статусе <b>«Закрыто / Успешно»</b> по соответствующим воронкам.</p>

            </div>

            <div class="hfs-section" id="calc">
                <h2>3) Как считается «сколько закрывали»</h2>
                <p>Для каждого тикета берётся:</p>
                <ul>
                    <li><b>Дата создания</b> тикета</li>
                    <li><b>Дата закрытия</b> (поле «Дата/Время решения тикета»)</li>
                </ul>
                <p>
                    Затем считается разница между ними — сколько времени прошло от создания тикета до его закрытия.
                </p>
            </div>

            <div class="hfs-section" id="summary">
                <h2>4) Что показывается в таблице (сводка)</h2>
                <p>Тикеты распределяются по диапазонам времени закрытия:</p>

                <div class="hfs-badges">
                    <span class="hfs-badge">&lt;24 часов</span>
                    <span class="hfs-badge">&lt;3 дней</span>
                    <span class="hfs-badge">&lt;7 дней</span>
                    <span class="hfs-badge">&lt;10 дней</span>
                    <span class="hfs-badge">&lt;20 дней</span>
                    <span class="hfs-badge">&lt;30 дней</span>
                    <span class="hfs-badge">&lt;60 дней</span>
                    <span class="hfs-badge">&gt;60 дней</span>
                </div>

                <p>По каждой строке выводится:</p>
                <ul>
                    <li><b>Количество</b> тикетов</li>
                    <li><b>Процент</b> от общего числа (за выбранный период)</li>
                </ul>

                <p>В конце есть строка <b>TOTAL</b> — общее количество тикетов за период.</p>
            </div>

            <div class="hfs-section" id="filters">
                <h2>5) Фильтры сверху: как ими пользоваться</h2>

                <div class="hfs-kv">
                    <div class="hfs-k">Резюме</div>
                    <div class="hfs-v">Можно выбрать одно или несколько значений</div>

                    <div class="hfs-k">Дата «от / по»</div>
                    <div class="hfs-v">Фильтр по дате закрытия тикета</div>

                    <div class="hfs-k">Ответственный</div>
                    <div class="hfs-v">Покажет тикеты, где выбранный сотрудник — ответственный</div>

                    <div class="hfs-k">Воронка</div>
                    <div class="hfs-v">Можно выбрать Контакт Центр / B2B / Logistic</div>

                    <div class="hfs-k">Кнопка «Показать»</div>
                    <div class="hfs-v">Применяет фильтры и строит отчёт</div>
                </div>

                <div class="hfs-note">
                    <b>По умолчанию:</b>
                    <ul style="margin-top:6px">
                        <li>Дата «от» — <b>первое число текущего месяца</b></li>
                        <li>Дата «по» — <b>сегодня</b></li>
                        <li>Ответственный/Резюме/Воронка — <b>все</b>, если не выбран конкретный</li>
                    </ul>
                </div>
            </div>

            <div class="hfs-section" id="details">
                <h2>6) Детализация (что будет при клике по строке)</h2>
                <p>
                    Можно нажать на строку (например, «&lt;7 дней»),
                    и ниже появится список тикетов, которые попали именно в этот диапазон.
                </p>

                <p>В детализации по тикету отображается:</p>
                <ul>
                    <li>ID тикета</li>
                    <li>Резюме (в виде названия, а не ID)</li>
                    <li>Время от создания до закрытия (берётся дата создания тикета и дата закрытия, и вычитается)</li>
                    <li>Диапазон времени</li>
                    <li>Дата создания</li>
                    <li>Дата закрытия</li>
                    <li>Ответственный</li>
                    <li>Должность</li>
                    <li>Воронка</li>
                </ul>
            </div>

            <div class="hfs-section" id="export">
                <h2>7) Экспорт в Excel (кнопка «Экспорт»)</h2>
                <p>
                    Кнопка <b>«Экспорт»</b> выгружает текущие данные отчёта в Excel-файл.
                    При нажатии появляется загрузчик «Формируем Excel…», а после подготовки файл скачивается.
                </p>

                <div class="hfs-callout">
                    <b>Почему может быть долго:</b> если тикетов много, Excel формируется дольше.
                    Страница при этом не перезагружается.
                </div>
            </div>

            <div class="hfs-section" id="empty">
                <h2>8) Если в отчёте «пусто» (0 тикетов)</h2>
                <ul>
                    <li>Выбрали период, где <b>нет закрытых тикетов</b> по дате закрытия.</li>
                    <li>У тикетов <b>не заполнено</b> поле «Дата закрытия» — такие тикеты <b>не попадают</b> в отчёт.</li>
                    <li>Выбрали конкретного ответственного/резюме/воронку, и по фильтрам ничего не подошло.</li>
                    <li>Тикеты не закрыты.</li>
                </ul>
            </div>
        </div>
    </div>
</div>
