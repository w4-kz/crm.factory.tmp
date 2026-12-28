<style>
    .sla-doc {
        --bg: #ffffff;
        --text: #111827;
        --muted: #6b7280;
        --border: #e5e7eb;
        --soft: #f8fafc;
        --soft2: #f3f4f6;
        --accent: #2563eb;
        --good: #16a34a;
        --bad: #dc2626;
        --warn: #f59e0b;

        max-width: 980px;
        margin: 24px auto;
        padding: 22px;
        background: var(--bg);
        color: var(--text);
        border: 1px solid var(--border);
        border-radius: 14px;
        box-shadow: 0 10px 30px rgba(17, 24, 39, 0.06);
        font: 14px/1.65 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Inter, Arial, "Noto Sans", "Helvetica Neue", sans-serif;
    }

    .sla-doc h1, .sla-doc h2, .sla-doc h3 {
        margin: 0 0 10px 0;
        line-height: 1.25;
        letter-spacing: -0.01em;
    }
    .sla-doc h1 { font-size: 28px; }
    .sla-doc h2 { font-size: 20px; margin-top: 22px; }
    .sla-doc h3 { font-size: 16px; margin-top: 14px; color: #0f172a; }

    .sla-doc p { margin: 8px 0; }
    .sla-doc .muted { color: var(--muted); }

    .sla-doc .hero {
        padding: 16px;
        border: 1px solid var(--border);
        background: linear-gradient(180deg, rgba(37,99,235,0.08), rgba(37,99,235,0.03));
        border-radius: 12px;
        margin-bottom: 14px;
    }


    .sla-doc .toc {
        margin: 14px 0 18px;
        padding: 14px;
        background: var(--soft);
        border: 1px solid var(--border);
        border-radius: 12px;
    }
    .sla-doc .toc-title { font-weight: 800; margin-bottom: 8px; }
    .sla-doc .toc ul { margin: 8px 0 0 18px; padding: 0; }
    .sla-doc .toc li { margin: 6px 0; }
    .sla-doc a { color: var(--accent); text-decoration: none; }
    .sla-doc a:hover { text-decoration: underline; }

    .sla-doc .callout {
        margin: 10px 0;
        padding: 12px 12px;
        border: 1px solid rgba(37,99,235,0.25);
        background: rgba(37,99,235,0.06);
        border-radius: 12px;
    }
    .sla-doc .callout.good {
        border-color: rgba(22,163,74,0.28);
        background: rgba(22,163,74,0.07);
    }
    .sla-doc .callout.warn {
        border-color: rgba(245,158,11,0.32);
        background: rgba(245,158,11,0.09);
    }

    .sla-doc .grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-top: 10px;
    }
    @media (max-width: 860px) { .sla-doc .grid-2 { grid-template-columns: 1fr; } }

    .sla-doc .box {
        border: 1px solid var(--border);
        border-radius: 12px;
        background: #fff;
        overflow: hidden;
    }
    .sla-doc .box .bh {
        padding: 10px 12px;
        border-bottom: 1px solid var(--border);
        background: var(--soft2);
        font-weight: 800;
    }
    .sla-doc .box .bb { padding: 12px 12px; }

    .sla-doc table {
        width: 100%;
        border-collapse: collapse;
        margin: 10px 0;
        border: 1px solid var(--border);
        border-radius: 12px;
        overflow: hidden;
    }
    .sla-doc th, .sla-doc td {
        padding: 10px 10px;
        border-bottom: 1px solid var(--border);
        vertical-align: top;
        text-align: left;
    }
    .sla-doc th {
        background: var(--soft2);
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
        color: #334155;
    }
    .sla-doc tr:last-child td { border-bottom: 0; }

    .sla-doc .pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        border: 1px solid var(--border);
        background: var(--soft);
        font-size: 12px;
        white-space: nowrap;
    }
    .sla-doc .pill.good { border-color: rgba(22,163,74,0.35); background: rgba(22,163,74,0.08); }
    .sla-doc .pill.bad  { border-color: rgba(220,38,38,0.35); background: rgba(220,38,38,0.08); }
    .sla-doc .pill.warn { border-color: rgba(245,158,11,0.35); background: rgba(245,158,11,0.10); }

    .sla-doc details {
        border: 1px solid var(--border);
        border-radius: 12px;
        background: #fff;
        margin: 10px 0;
        overflow: hidden;
    }
    .sla-doc summary {
        cursor: pointer;
        padding: 10px 12px;
        background: var(--soft2);
        font-weight: 800;
        outline: none;
    }
    .sla-doc details .details-b { padding: 12px 12px; }

    .sla-doc ul, .sla-doc ol { margin: 8px 0 0 18px; }
    .sla-doc .hr { height: 1px; background: var(--border); margin: 16px 0; }
</style>

<div class="sla-doc">
    <div class="hero">
        <h1>Как работает SLA дашборд по тикетам</h1>
        <p class="muted">
            Страница показывает сколько тикетов <b>в срок</b>, сколько <b>просрочено</b> и где чаще всего возникают задержки
            (по воронкам, стадиям, ответственным и “резюме”).
        </p>
    </div>

    <nav class="toc">
        <div class="toc-title">Содержание</div>
        <ul>
            <li><a href="#what">Что это за дашборд</a></li>
            <li><a href="#kpi">Что именно показывает</a></li>
            <li><a href="#time">Как считается время</a></li>
            <li><a href="#sla">Откуда берётся SLA</a></li>
            <li><a href="#filters">Фильтры сверху</a></li>
            <li><a href="#blocks">Что означают блоки на странице</a></li>
            <li><a href="#read">Как правильно читать “В срок / Просрочено”</a></li>
            <li><a href="#notes">Важные моменты</a></li>
        </ul>
    </nav>

    <h2 id="what">Что это за дашборд</h2>
    <p>
        Это страница, которая показывает <b>скорость обработки тикетов</b> и <b>соблюдение SLA</b>.
    </p>
    <p>
        <b>SLA</b> — это “нормативное время”, за которое тикет должен пройти стадию
        (например “Новый”, “В работе” и т.д.).
        Если тикет в стадии дольше нормы — он считается <span class="pill bad">просроченным</span>.
    </p>

    <h2 id="kpi">Что именно показывает</h2>
    <div class="grid-2">
        <div class="box">
            <div class="bh">Верхние карточки</div>
            <div class="bb">
                <ul>
                    <li><b>Всего тикетов</b> — сколько тикетов попало в выбранные условия.</li>
                    <li><b>В срок</b> — сколько тикетов уложились в SLA.</li>
                    <li><b>Просрочено</b> — сколько тикетов превысили SLA.</li>
                    <li><b>Среднее время в стадии</b> — среднее время по тикетам.</li>
                </ul>
                <div class="callout good">
                    <b>Подсказка:</b> почти все цифры на странице кликабельны — по клику откроется список тикетов.
                </div>
            </div>
        </div>
    </div>

    <h2 id="time">Как считается время</h2>
    <p>
        Важно: время считается <b>только по рабочим часам</b>, а не “календарно”.
    </p>
    <ul>
        <li>учитываются <b>рабочие дни</b> (Пн–Пт);</li>
        <li>учитываются <b>рабочие часы</b> (09:00–20:00);</li>
        <li><b>выходные и праздники</b> не считаются.</li>
    </ul>

    <div class="callout warn">
        <b>Пример:</b> если тикет стоял с пятницы вечера до понедельника утра —
        выходные не добавятся к времени.
    </div>

    <h2 id="sla">Откуда берётся SLA</h2>
    <p>
        SLA задаётся отдельно для стадий и воронок: у каждой стадии может быть своя “норма времени”.
    </p>
    <p>
        Иногда для конкретного <b>резюме</b> SLA может быть другим.
        Тогда дашборд использует именно “особый SLA” для этого резюме (если он настроен).
    </p>

    <h2 id="filters">Фильтры сверху</h2>
    <table>
        <thead>
        <tr>
            <th>Фильтр</th>
            <th>Что делает</th>
        </tr>
        </thead>
        <tbody>
        <tr>
            <td><b>Резюме</b></td>
            <td>Показывает тикеты только по выбранным “типам/резюме”.</td>
        </tr>
        <tr>
            <td><b>Дата “С / По”</b></td>
            <td>Ограничивает тикеты по <b>дате создания</b> (когда тикет был создан).</td>
        </tr>
        <tr>
            <td><b>Воронка</b></td>
            <td>Можно выбрать направление: КЦ / B2B / Logistic / Бухгалтерия / Юристы / Маркетинг или “Все”.</td>
        </tr>
        <tr>
            <td><b>Стадия</b></td>
            <td>Можно смотреть отдельно “Новый”, “В работе”, “Передан в SD”, “Обработан” или “Все стадии”.</td>
        </tr>
        <tr>
            <td><b>Ответственный</b></td>
            <td>Показывает тикеты конкретного сотрудника.</td>
        </tr>
        </tbody>
    </table>

    <h2 id="blocks">Что означают блоки на странице</h2>

    <details>
        <summary>Нагрузка по воронкам</summary>
        <div class="details-b">
            <p>
                Показывает, где больше всего тикетов и где больше всего просрочек.
                Есть переключатель:
            </p>
            <ul>
                <li><b>Тикеты</b> — количество тикетов по каждой воронке.</li>
                <li><b>% просроченных</b> — доля просроченных тикетов по каждой воронке.</li>
            </ul>
        </div>
    </details>

    <details>
        <summary>Доля просроченных (круг)</summary>
        <div class="details-b">
            <p>
                Это индикатор, какая часть тикетов <b>с SLA</b> оказалась просрочена (в процентах).
            </p>
        </div>
    </details>

    <details>
        <summary>Резюме с наибольшими отклонениями SLA</summary>
        <div class="details-b">
            <p>
                Список “резюме/типов обращений”, где чаще всего идут проблемы со сроками:
                сколько тикетов, сколько просрочено, процент и среднее превышение SLA.
                Также видно, в каких воронках по этому резюме больше просрочек.
            </p>
            <div class="callout good">
                <b>Подсказка:</b> цифры в таблице кликабельны — можно открыть соответствующие тикеты.
            </div>
        </div>
    </details>

    <details>
        <summary>Топ ответственных по просрочкам</summary>
        <div class="details-b">
            <p>
                Показывает сотрудников, у которых больше всего просроченных тикетов в выбранный период.
                Клик по числу просрочек — откроет список тикетов.
            </p>
        </div>
    </details>

    <details>
        <summary>Стадии с наибольшими просрочками</summary>
        <div class="details-b">
            <p>
                Показывает, на каких стадиях чаще всего тикеты выходят за SLA.
            </p>
        </div>
    </details>

    <details>
        <summary>Графики: просроченные тикеты по сотрудникам и стадиям</summary>
        <div class="details-b">
            <p>
                Для каждой стадии строится график: по оси X — сотрудники, по оси Y — сколько у них просроченных тикетов
                на этой стадии. Клик по столбцу открывает список тикетов.
            </p>
        </div>
    </details>

    <h2 id="read">Как правильно читать “В срок / Просрочено”</h2>
    <ul>
        <li><span class="pill good">В срок</span> — тикеты, у которых есть SLA и нигде не было просрочки.</li>
        <li><span class="pill bad">Просрочено</span> — тикеты, где хотя бы на одной стадии время превысило SLA.</li>
        <li><span class="pill warn">С SLA</span> — тикеты, где удалось найти правило SLA.</li>
    </ul>

    <h2 id="notes">Важные моменты</h2>
    <div class="callout warn">
        <ul>
            <li>Дашборд отбирает тикеты по <b>дате создания</b>, а не по дате закрытия.</li>
            <li>Время считается <b>в рабочих часах</b>, поэтому может отличаться от “реального календарного времени”.</li>
            <li>Один тикет может встречаться в нескольких местах, потому что он проходит несколько стадий.</li>
        </ul>
    </div>

    <div class="hr"></div>
</div>
