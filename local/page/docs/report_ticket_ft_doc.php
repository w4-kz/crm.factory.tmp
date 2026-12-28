<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Отчёт “Время первой реакции” — инструкция для сотрудников</title>
    <style>
        :root{
            --bg:#ffffff; --text:#111827; --muted:#6b7280; --line:#e5e7eb;
            --card:#f9fafb; --accent:#2563eb; --ok:#16a34a; --warn:#f59e0b;
        }
        body{font-family:system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;background:var(--bg);color:var(--text);margin:0}
        .wrap{max-width:980px;margin:0 auto;padding:24px}
        h1{font-size:28px;margin:0 0 10px}
        h2{font-size:18px;margin:28px 0 12px}
        h3{font-size:15px;margin:18px 0 8px}
        p{margin:8px 0;line-height:1.55}
        .muted{color:var(--muted)}
        .card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:16px;margin:12px 0}
        .grid{display:grid;gap:12px}
        @media (min-width:900px){.grid-2{grid-template-columns:1fr 1fr}}
        ul{margin:8px 0 8px 20px}
        li{margin:6px 0;line-height:1.5}
        table{width:100%;border-collapse:collapse;margin:8px 0}
        th,td{border:1px solid var(--line);padding:10px;vertical-align:top}
        th{background:#f3f4f6;text-align:left}
        .note{border-left:4px solid var(--accent);padding:10px 12px;background:#f1f5ff;border-radius:8px;margin:12px 0}
        .ok{border-left:4px solid var(--ok);padding:10px 12px;background:#f0fdf4;border-radius:8px;margin:12px 0}
        .warn{border-left:4px solid var(--warn);padding:10px 12px;background:#fffbeb;border-radius:8px;margin:12px 0}
        .steps ol{margin:8px 0 8px 18px}
        .steps li{margin:8px 0}
        code{background:#eef2ff;border:1px solid #e5e7eb;border-radius:6px;padding:1px 6px}
    </style>
</head>
<body>
<div class="wrap">

    <h1>Отчёт “Время первой реакции”</h1>
    <p class="muted">
        Отчёт показывает, как быстро сотрудники берут тикеты в работу.
        Он помогает видеть, где реагируют быстро, а где задержки случаются чаще всего.
    </p>

    <div class="ok">
        <b>Важно:</b> “Первая реакция” — это <b>первый перевод тикета</b>
        из <b>“Новый”</b> в <b>“В работе”</b>.
    </div>

    <h2>1) Что именно считается “первой реакцией”</h2>
    <div class="card">
        <p>
            Отчёт ищет в истории тикета <b>первое событие смены стадии</b>, где стадия изменилась:
        </p>
        <ul>
            <li><b>Было:</b> “Новый”</li>
            <li><b>Стало:</b> “В работе”</li>
        </ul>
        <p class="muted">
            Любые другие действия (комментарии, просмотры, редактирование полей и т.п.) в расчёт “первой реакции” не входят.
        </p>
    </div>

    <h2>2) Как считается время</h2>
    <div class="card">
        <p>
            Для каждого тикета считается разница:
            <b>время первой реакции</b> − <b>время создания тикета</b>.
        </p>
        <ul>
            <li><b>Время создания тикета</b> — дата/время, когда тикет был создан.</li>
            <li><b>Время первой реакции</b> — дата/время события “Новый → В работе”.</li>
        </ul>
        <div class="note">
            Если тикет создан, но ни разу не был переведён “Новый → В работе”, он <b>не попадает</b> в отчёт.
        </div>
    </div>

    <h2>3) Как пользоваться отчётом</h2>
    <div class="grid grid-2">
        <div class="card steps">
            <h3>Шаги</h3>
            <ol>
                <li>Выберите фильтры (при необходимости).</li>
                <li>Нажмите <b>“Показать”</b>.</li>
                <li>Посмотрите сводную таблицу — распределение по интервалам.</li>
                <li>Для выгрузки нажмите <b>“Экспорт”</b> (Excel).</li>
            </ol>
        </div>
        <div class="card">
            <h3>Что вы увидите</h3>
            <ul>
                <li><b>Сводку</b> по интервалам (сколько и какой процент).</li>
                <li><b>Детализацию</b> (список тикетов внутри выбранного интервала).</li>
                <li><b>Excel</b> с теми же данными для анализа.</li>
            </ul>
        </div>
    </div>

    <h2>4) Фильтры отчёта</h2>
    <div class="card">
        <table>
            <thead>
            <tr>
                <th style="width:220px">Поле</th>
                <th>Что делает</th>
                <th style="width:320px">Как работает в текущей версии</th>
            </tr>
            </thead>
            <tbody>
            <tr>
                <td><b>Резюме</b></td>
                <td>Показывает только тикеты с выбранными значениями “Резюме”.</td>
                <td class="muted">Можно выбрать несколько значений.</td>
            </tr>

            <tr>
                <td><b>Дата с</b> / <b>Дата по</b></td>
                <td>Ограничивает период по <b>дате создания тикета</b>.</td>
                <td class="muted">В отчёт попадут тикеты, созданные в выбранном диапазоне дат.</td>
            </tr>

            <tr>
                <td><b>Ответственный</b></td>
                <td>Показывает тикеты по выбранному сотруднику.</td>
                <td>
                    <b>Важно:</b> фильтр работает по тому, <b>кто сделал первую реакцию</b>
                    (кто перевёл “Новый → В работе”), а не по текущему ответственному в карточке тикета.
                </td>
            </tr>

            <tr>
                <td><b>Воронка</b></td>
                <td>Фильтрует по направлению: Контакт Центр / B2B / Logistic.</td>
                <td>
                    <ul style="margin:6px 0 6px 18px">
                        <li><b>Если выбрано “Все”</b> — отчёт показывает <b>только</b> воронки <b>13 / 14 / 15</b>.</li>
                        <li><b>Если выбрана конкретная</b> — берётся воронка, в которой тикет был <b>на момент первой реакции</b>.</li>
                    </ul>
                </td>
            </tr>
            </tbody>
        </table>

        <div class="warn">
            <b>Почему это важно:</b> тикет могут переносить между воронками и менять ответственных.
            Поэтому отчёт “привязывается” к моменту первой реакции, чтобы метрика была честной.
        </div>
    </div>

    <h2>5) Как читать сводную таблицу</h2>
    <div class="card">
        <p>
            В таблице интервалов две основные колонки:
            <b>Количество</b> и <b>Процент</b>.
        </p>
        <ul>
            <li><b>Количество</b> — сколько тикетов попало в интервал.</li>
            <li><b>Процент</b> — доля от общего количества тикетов в отчёте.</li>
            <li><b>TOTAL</b> — итог по всем тикетам, которые попали в отчёт по фильтрам.</li>
        </ul>

        <h3>Интервалы (группы времени)</h3>
        <table>
            <thead>
            <tr>
                <th>Группа</th>
                <th>Что означает</th>
            </tr>
            </thead>
            <tbody>
            <tr><td><b>&lt;30 мин</b></td><td>Реакция менее чем за 30 минут.</td></tr>
            <tr><td><b>&lt;1 часа</b></td><td>От 30 минут до 1 часа.</td></tr>
            <tr><td><b>&lt;3 часов</b></td><td>От 1 до 3 часов.</td></tr>
            <tr><td><b>&lt;5 часов</b></td><td>От 3 до 5 часов.</td></tr>
            <tr><td><b>&lt;8 часов</b></td><td>От 5 до 8 часов.</td></tr>
            <tr><td><b>&lt;12 часов</b></td><td>От 8 до 12 часов.</td></tr>
            <tr><td><b>&lt;18 часов</b></td><td>От 12 до 18 часов.</td></tr>
            <tr><td><b>&lt;24 часов</b></td><td>От 18 до 24 часов.</td></tr>
            <tr><td><b>&gt;24 часов</b></td><td>Более 24 часов.</td></tr>
            </tbody>
        </table>
    </div>

    <h2>6) Экспорт в Excel</h2>
    <div class="card steps">
        <h3>Как скачать</h3>
        <ol>
            <li>Выберите фильтры и нажмите <b>“Показать”</b>.</li>
            <li>Нажмите <b>“Экспорт”</b>.</li>
            <li>Появится сообщение <i>“Формируем Excel… это может занять несколько минут”</i>.</li>
            <li>Когда файл будет готов — он начнёт скачиваться автоматически, а сообщение исчезнет.</li>
        </ol>
        <div class="note">
            Экспорт не перезагружает страницу. Если файл формируется долго, индикатор исчезнет сам (есть ограничение по времени ожидания).
        </div>
    </div>

    <h2>7) Частые вопросы</h2>

    <div class="card">
        <h3>Почему я не вижу некоторые тикеты?</h3>
        <ul>
            <li>Тикет создан в периоде, но его ещё не переводили <b>“Новый → В работе”</b>.</li>
            <li>Тикет создан вне выбранного диапазона дат (фильтр по дате создания).</li>
            <li>Выбран фильтр “Ответственный”, а первую реакцию делал другой сотрудник.</li>
        </ul>
    </div>

    <div class="card">
        <h3>Почему “Ответственный” в фильтре не совпадает с ответственным в карточке?</h3>
        <p>
            Потому что в отчёте “Ответственный” = <b>кто сделал первую реакцию</b> (кто перевёл тикет в “В работе”).
            В карточке тикета “Ответственный” мог быть изменён позже.
        </p>
    </div>

</div>
</body>
</html>
