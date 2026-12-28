BX.namespace("BX");

if (typeof BX.HfsCustomizationTicketKanbanSLAOn === "undefined") {

    BX.HfsCustomizationTicketKanbanSLAOn = function () {
        this._id = 0;
        this._settings = {};

        // Рабочее время по умолчанию (если с бэка не пришло)
        this.workdayStartHour = 9;
        this.workdayStartMinute = 0;
        this.workdayEndHour = 20;
        this.workdayEndMinute = 0;

        // Праздники вида ["01.01","08.03",...]
        this.yearHolidays = [];

        // "Последний рабочий момент"
        this._workingNow = null;

        this._lifeTimerId = null;
        this._slaTimerId = null;

        // DOM-элементы таймеров: часы, минуты, секунды
        this._elements = {
            "hfs-ticket-sla-detail-timer-life":  { hours: null, minutes: null, seconds: null },
            "hfs-ticket-sla-detail-timer":       { hours: null, minutes: null, seconds: null }
        };
    };

    BX.HfsCustomizationTicketKanbanSLAOn.prototype = {

        initialize: function (id, config) {
            this._id = id;
            this._settings = config || {};

            // Настройки рабочего времени и праздников
            this.workdayStartHour   = parseInt(this.getSetting('workdayStartHour',   this.workdayStartHour), 10);
            this.workdayStartMinute = parseInt(this.getSetting('workdayStartMinute', this.workdayStartMinute), 10);
            this.workdayEndHour     = parseInt(this.getSetting('workdayEndHour',     this.workdayEndHour), 10);
            this.workdayEndMinute   = parseInt(this.getSetting('workdayEndMinute',   this.workdayEndMinute), 10);
            this.yearHolidays       = this.getSetting('yearHolidays', []);

            BX.ready(BX.proxy(this.initDetail, this));
        },

        getSetting: function (name, defaultVal) {
            return typeof this._settings[name] !== 'undefined'
                ? this._settings[name]
                : defaultVal;
        },

        // Инициализация детальной формы: строим верстку и запускаем таймеры
        initDetail: function () {
            var containerId = this.getSetting('containerId', 'hfs-ticket-sla-detail-root');
            var container = BX(containerId);
            if (!container) {
                console.warn('HfsCustomizationTicketKanbanSLAOn: container not found', containerId);
                return;
            }

            var layout = this.buildLayout();
            container.appendChild(layout);

            this.startTimers();
        },

        // Строим HTML таймеров через BX.create (HH:MM:SS)
        buildLayout: function () {
            var self = this;

            function buildTimerBlock(rootId) {
                var hoursEl   = BX.create('div', { props: { className: 'timer__item timer__hours' },   text: '00' });
                var minutesEl = BX.create('div', { props: { className: 'timer__item timer__minutes' }, text: '00' });
                var secondsEl = BX.create('div', { props: { className: 'timer__item timer__seconds' }, text: '00' });

                self._elements[rootId] = {
                    hours:   hoursEl,
                    minutes: minutesEl,
                    seconds: secondsEl
                };

                return BX.create('div', {
                    props: { className: 'hfs-ticket-sla-detail-timer', id: rootId },
                    children: [
                        BX.create('div', {
                            props: { className: 'timer' },
                            children: [
                                hoursEl,
                                BX.create('div', { props: { className: 'separator' }, text: ':' }),
                                minutesEl,
                                BX.create('div', { props: { className: 'separator' }, text: ':' }),
                                secondsEl
                            ]
                        })
                    ]
                });
            }

            var lifeBlock = BX.create('div', {
                props: { className: 'hfs-container-detail-timer-life' },
                children: [
                    buildTimerBlock('hfs-ticket-sla-detail-timer-life')
                ]
            });

            var slaBlock = BX.create('div', {
                props: { className: 'hfs-container-detail-timer-sla' },
                children: [
                    buildTimerBlock('hfs-ticket-sla-detail-timer')
                ]
            });

            return BX.create('div', {
                props: { className: 'hfs-container-detail-timer' },
                children: [lifeBlock, slaBlock]
            });
        },

        // Запуск интервалов
        startTimers: function () {
            var self = this;

            this.updateLifeTimer();
            this.updateSlaTimer();

            this._lifeTimerId = setInterval(function () {
                self.updateLifeTimer();
            }, 1000);

            this._slaTimerId = setInterval(function () {
                self.updateSlaTimer();
            }, 1000);
        },

        // Склонение числительных (для data-title)
        declensionNum: function (num, words) {
            return words[(num % 100 > 4 && num % 100 < 20)
                ? 2
                : [2, 0, 1, 1, 1, 2][num % 10 < 5 ? num % 10 : 5]
                ];
        },

        // Проставляем значения в один таймер (HH:MM:SS)
        setTimerValues: function (key, hours, minutes, seconds) {
            var els = this._elements[key];
            if (!els) {
                return;
            }

            els.hours.textContent   = String(hours).padStart(2, '0');
            els.minutes.textContent = String(minutes).padStart(2, '0');
            els.seconds.textContent = String(seconds).padStart(2, '0');

            els.hours.dataset.title   = this.declensionNum(hours,   ['час', 'часа', 'часов']);
            els.minutes.dataset.title = this.declensionNum(minutes, ['минута', 'минуты', 'минут']);
            els.seconds.dataset.title = this.declensionNum(seconds, ['секунда', 'секунды', 'секунд']);
        },

        // Обновление "Общее время" с учётом рабочего времени
        updateLifeTimer: function () {
            var createdTime = this.getSetting('createdTime', null);
            if (!createdTime) {
                return;
            }

            var created = new Date(createdTime);
            if (isNaN(created.getTime())) {
                return;
            }

            var endWorking = this.getWorkingNow();

            if (endWorking <= created) {
                this.setTimerValues('hfs-ticket-sla-detail-timer-life', 0, 0, 0);
                return;
            }

            var workedSec = this.getWorkingSecondsBetween(created, endWorking);

            var hours        = Math.floor(workedSec / 3600);
            var minutes      = Math.floor((workedSec % 3600) / 60);
            var seconds      = workedSec % 60;

            this.setTimerValues('hfs-ticket-sla-detail-timer-life', hours, minutes, seconds);
        },

        // Обновление "SLA: осталось" с заморозкой вне рабочего времени
        updateSlaTimer: function () {
            var movedTimeStr           = this.getSetting('movedTime', null);
            var slaDeadlineStr         = this.getSetting('slaDeadline', null);
            var slaDeadlineRealTimeStr = this.getSetting('slaDeadlineRealTime', null);

            if (!movedTimeStr || !slaDeadlineStr) {
                return;
            }

            var itemData = {
                'MOVED_TIME':             movedTimeStr,
                'SLA_DEADLINE':           slaDeadlineStr,
                'SLA_DEADLINE_REAL_TIME': slaDeadlineRealTimeStr
            };

            var remainingSec = this.getRemainingSlaSeconds(itemData);

            var hours   = Math.floor(remainingSec / 3600);
            var minutes = Math.floor((remainingSec % 3600) / 60);
            var seconds = remainingSec % 60;

            this.setTimerValues('hfs-ticket-sla-detail-timer', hours, minutes, seconds);
        },

        // ===== календарь: праздники/выходные =====

        isHoliday: function (dateObj) {
            if (!this.yearHolidays || !this.yearHolidays.length) {
                return false;
            }
            var d = ('0' + dateObj.getDate()).slice(-2);
            var m = ('0' + (dateObj.getMonth() + 1)).slice(-2);
            var key = d + '.' + m; // "01.01"

            return this.yearHolidays.indexOf(key) !== -1;
        },

        // Сб/Вс
        isWeekend: function (dateObj) {
            var day = dateObj.getDay();
            return day === 0 || day === 6;
        },

        // Нерабочий день
        isNonWorkingDay: function (dateObj) {
            return this.isWeekend(dateObj) || this.isHoliday(dateObj);
        },

        // "Текущее рабочее время" (двигается только в рабочие часы)
        getWorkingNow: function () {
            var realNow = new Date();

            if (this._workingNow === null) {
                this._workingNow = this.getLastWorkingMoment(realNow);
                return this._workingNow;
            }

            // Выходной/праздник — счётчик стоит
            if (this.isNonWorkingDay(realNow)) {
                return this._workingNow;
            }

            var hour = realNow.getHours();
            var minute = realNow.getMinutes();

            if (
                (hour > this.workdayStartHour && hour < this.workdayEndHour) ||
                (hour === this.workdayStartHour && minute >= this.workdayStartMinute) ||
                (hour === this.workdayEndHour && minute <= this.workdayEndMinute)
            ) {
                this._workingNow = realNow;
            }

            return this._workingNow;
        },

        getLastWorkingMoment: function (realNow) {
            var last = new Date(realNow.getTime());
            var hour = last.getHours();
            var minute = last.getMinutes();

            // Если нерабочий день — отматываем к последнему рабочему, конец дня
            if (this.isNonWorkingDay(last)) {
                do {
                    last.setDate(last.getDate() - 1);
                } while (this.isNonWorkingDay(last));

                last.setHours(this.workdayEndHour, this.workdayEndMinute, 0, 0);
                return last;
            }

            // В рабочее время
            if (
                (hour > this.workdayStartHour && hour < this.workdayEndHour) ||
                (hour === this.workdayStartHour && minute >= this.workdayStartMinute) ||
                (hour === this.workdayEndHour && minute <= this.workdayEndMinute)
            ) {
                return last;
            }

            // После конца рабочего дня
            if (hour > this.workdayEndHour || (hour === this.workdayEndHour && minute > this.workdayEndMinute)) {
                last.setHours(this.workdayEndHour, this.workdayEndMinute, 0, 0);
                return last;
            }

            // До начала рабочего — конец предыдущего рабочего дня
            if (hour < this.workdayStartHour) {
                do {
                    last.setDate(last.getDate() - 1);
                } while (this.isNonWorkingDay(last));

                last.setHours(this.workdayEndHour, this.workdayEndMinute, 0, 0);
                return last;
            }

            return last;
        },

        // Рабочие секунды между двумя датами
        getWorkingSecondsBetween: function (startDate, endDate) {
            var start = new Date(startDate.getTime());
            var end   = new Date(endDate.getTime());

            if (end <= start) {
                return 0;
            }

            var totalSec = 0;

            var day    = new Date(start.getFullYear(), start.getMonth(), start.getDate(), 0, 0, 0, 0);
            var endDay = new Date(end.getFullYear(), end.getMonth(), end.getDate(), 0, 0, 0, 0);

            while (day <= endDay) {
                // Пропускаем выходные/праздники
                if (!this.isNonWorkingDay(day)) {
                    var workStart = new Date(
                        day.getFullYear(), day.getMonth(), day.getDate(),
                        this.workdayStartHour, this.workdayStartMinute, 0, 0
                    );
                    var workEnd = new Date(
                        day.getFullYear(), day.getMonth(), day.getDate(),
                        this.workdayEndHour, this.workdayEndMinute, 0, 0
                    );

                    var from = workStart;
                    if (start > from) {
                        from = start;
                    }

                    var to = workEnd;
                    if (end < to) {
                        to = end;
                    }

                    if (to > from) {
                        totalSec += Math.floor((to - from) / 1000);
                    }
                }

                day.setDate(day.getDate() + 1);
            }

            return totalSec;
        },

        /**
         * Оставшиеся SLA-секунды:
         *
         * fullSlaSec = SLA_DEADLINE - MOVED_TIME
         * workedSec  = max(0, workingNow - MOVED_TIME), не больше fullSlaSec
         * remaining  = max(0, fullSlaSec - workedSec)
         *
         * Вне рабочего времени workingNow не растёт → SLA стоит.
         */
        getRemainingSlaSeconds: function (itemData) {
            var movedTime           = new Date(itemData['MOVED_TIME']);
            var now                 = new Date();
            var slaDeadline         = new Date(itemData['SLA_DEADLINE']);
            var slaDeadlineRealTime = new Date(itemData['SLA_DEADLINE_REAL_TIME']);

            function isSameDay(a, b) {
                return a.getFullYear() === b.getFullYear()
                    && a.getMonth() === b.getMonth()
                    && a.getDate() === b.getDate();
            }

            var deadline;

            // Если REAL-дедлайн на сегодня — используем его, иначе обычный
            if (!isNaN(+slaDeadlineRealTime) && isSameDay(slaDeadlineRealTime, now)) {
                deadline = slaDeadlineRealTime;
            } else {
                deadline = slaDeadline;
            }

            var workingNow = this.getWorkingNow();

            // Кривые данные — просто считаем от рабочего now до дедлайна
            if (isNaN(movedTime.getTime()) || isNaN(deadline.getTime())) {
                var diffFallback = Math.max(0, deadline - workingNow);
                return Math.floor(diffFallback / 1000);
            }

            var fullSlaSec = Math.max(0, Math.floor((deadline - movedTime) / 1000));

            // SLA ещё не стартовало (рабочее "сейчас" до момента входа)
            if (workingNow <= movedTime) {
                return fullSlaSec;
            }

            var workedSec = Math.floor((workingNow - movedTime) / 1000);
            if (workedSec < 0) {
                workedSec = 0;
            }
            if (workedSec > fullSlaSec) {
                workedSec = fullSlaSec;
            }

            var remaining = fullSlaSec - workedSec;
            if (remaining < 0) {
                remaining = 0;
            }

            return remaining;
        }
    };

    // Фабричный метод
    BX.HfsCustomizationTicketKanbanSLAOn.create = function (id, config) {
        var self = new BX.HfsCustomizationTicketKanbanSLAOn();
        self.initialize(id, config);
        return self;
    };
}
