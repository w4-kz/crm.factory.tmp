BX.namespace("BX");
if (typeof(BX.HfsCustomizationTicketKanbanSLA) === "undefined") {
    BX.HfsCustomizationTicketKanbanSLA = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this.isDev = false;

        this._itemIDs = [];
        this._stageIDs = [];
        this.slaData = {};
        this.slaTimerData = {};
        this.firstLoadTickets = {};
        this._isFirstLoad = true;
        this._isKanbanGridReload = false;
        this._timerUpdatePeriode = 1; // Периодичность обновления таймера (количество секунд)
        this.addItemIDs = [];
        this.isAddItems = false;
        // HTML-class колонки статуса в Канбане
        this._htmlClassKanbanStageColumn = 'main-kanban-column-body';
        // HTML-class элемента Канбана
        this._htmlClassKanbanItem = 'main-kanban-item';
        // HTML-class Title элемента Канбана
        this._htmlClassTimerPlacement = 'crm-kanban-item-title';

        this.achtungTime = 300; // Подсветка Таймера (количество секунд)
        this.achtungYellow = 0.6666; // Соотношение {SLA:осталось} / {SLA} для ЖЕЛТОГО цвета
        this.achtungRed = 0.3333; // Соотношение {SLA:осталось} / {SLA} для КРАСНОГО цвета

        //если с бэка ничего нет, берём дефолтное значение
        this.workdayStartHour = 9;
        this.workdayStartMinute = 0;
        this.workdayEndHour = 20;
        this.workdayEndMinute = 0;

        // Праздники (строки вида "01.01", "08.03", ...)
        this.yearHolidays = [];

        // "Текущее" рабочее время, используется для расчёта SLA: осталось
        this._workingNow = null;
    };
    BX.HfsCustomizationTicketKanbanSLA.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            this.isDev = this.getSetting('isDev', false);

            this.workdayStartHour   = parseInt(this.getSetting('workdayStartHour',   this.workdayStartHour), 10);
            this.workdayStartMinute = parseInt(this.getSetting('workdayStartMinute', this.workdayStartMinute), 10);
            this.workdayEndHour     = parseInt(this.getSetting('workdayEndHour',     this.workdayEndHour), 10);
            this.workdayEndMinute   = parseInt(this.getSetting('workdayEndMinute',   this.workdayEndMinute), 10);
            this.yearHolidays       = this.getSetting('yearHolidays', []);

            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsCustomizationTicketKanbanSLA: could not find service URL.';
            }
            this.firstLoadTickets = this.getSetting('firstLoadTickets', {});
            if(this._isFirstLoad && this.firstLoadTickets !== {}) {
                let result = this.setSlaTimerData();
                if(result)
                    this.kanbanOnFirstLoad();
            }
            // перехват события: Kanban.Grid:addItem
            BX.addCustomEvent(
                'Kanban.Grid:addItem', // событие вызывается при: фильтре|добавлении быстр. задачи|
                BX.delegate(this.handlerKanbanGridAddItem, this)
            );
            // Kanban.Grid:onItemMoved: Вызывается при перемещении Тикета в канбане
            BX.addCustomEvent(
                'Kanban.Grid:onItemMoved',
                BX.delegate(this.handlerKanbanGridOnItemMoved, this)
            );
            //todo: 20251112: пока закомментировал, возможно пригодится.
            // событие вызывается при: окончании формирования всех элементов: Завершение формирования всех гридов
            /*BX.addCustomEvent(
                'onAjaxSuccessFinish',
                BX.delegate(this.kanbanGridOnRender, this)
            );*/
            // todo: 20251104: Не помню для чего это событие.
            //  Оставил пока на всяк случай
            //  (see: crm.guo.local(GIT_NEW)\local\classes\Tasks\js\TaskColorKanban.js)
            // SidePanel.Slider:onMessage
            /*BX.addCustomEvent(
                'SidePanel.Slider:onMessage',
                BX.delegate(this.SliderOnMessage, this)
            );*/
            console.log('this');
            console.log(this);
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },

        /**
         * Проверка: дата является праздничным днём (как будто вне рабочего времени)
         * this.yearHolidays: ["01.01","08.03",...]
         */
        isHoliday: function(dateObj) {
            if (!this.yearHolidays || !this.yearHolidays.length) {
                return false;
            }
            var d = ('0' + dateObj.getDate()).slice(-2);
            var m = ('0' + (dateObj.getMonth() + 1)).slice(-2);
            var key = d + '.' + m; // "01.01"

            return this.yearHolidays.indexOf(key) !== -1;
        },

        /**
         * Выходной день: суббота (6) или воскресенье (0)
         */
        isWeekend: function(dateObj) {
            var day = dateObj.getDay();
            return day === 0 || day === 6;
        },

        /**
         * Нерабочий день = праздник ИЛИ выходной
         */
        isNonWorkingDay: function(dateObj) {
            return this.isWeekend(dateObj) || this.isHoliday(dateObj);
        },

        /**
         * Возвращает последний "рабочий" момент времени:
         *  - если сейчас рабочее время и не праздник — это реальное текущее время;
         *  - если после конца рабочего дня — это конец текущего рабочего дня;
         *  - если до начала рабочего дня — это конец предыдущего рабочего дня;
         *  - если текущий день — праздник, то время не двигается (как вне рабочего).
         */
        getWorkingNow: function () {
            var realNow = new Date();

            // Если ещё не инициализировали _workingNow, делаем это
            if (this._workingNow === null) {
                this._workingNow = this.getLastWorkingMoment(realNow);
                return this._workingNow;
            }

            // Праздничный / выходной день — считаем, что рабочее время "стоит"
            if (this.isNonWorkingDay(realNow)) {
                return this._workingNow;
            }

            var hour = realNow.getHours();
            var minute = realNow.getMinutes();

            // Рабочее время (включая границы)
            if (
                (hour > this.workdayStartHour && hour < this.workdayEndHour) ||                        // между 10:00 и 19:59
                (hour === this.workdayStartHour && minute >= this.workdayStartMinute) ||               // с 09:00 до 09:59
                (hour === this.workdayEndHour && minute <= this.workdayEndMinute)                      // с 20:00 до workdayEndMinute
            ) {
                this._workingNow = realNow;
            }
            // Вне рабочего времени _workingNow не меняем (остаётся последний рабочий момент)

            return this._workingNow;
        },

        /**
         * Возвращает объект Date, соответствующий последнему рабочему моменту.
         * Учитывает праздничные дни как полностью нерабочие (прыгаем на предыдущий рабочий день).
         */
        getLastWorkingMoment: function(realNow) {
            var last = new Date(realNow.getTime());
            var hour = last.getHours();
            var minute = last.getMinutes();

            // Если сегодня праздник/выходной — ищем последний рабочий день и ставим конец рабочего дня
            if (this.isNonWorkingDay(last)) {
                do {
                    last.setDate(last.getDate() - 1);
                } while (this.isNonWorkingDay(last)); // если несколько праздников/выходных подряд

                last.setHours(this.workdayEndHour, this.workdayEndMinute, 0, 0);
                return last;
            }


            // Если сейчас рабочее время — возвращаем текущее
            if (
                (hour > this.workdayStartHour && hour < this.workdayEndHour) ||
                (hour === this.workdayStartHour && minute >= this.workdayStartMinute) ||
                (hour === this.workdayEndHour && minute <= this.workdayEndMinute)
            ) {
                return last;
            }

            // Если после конца рабочего дня — последний рабочий момент сегодня в конце рабочего дня
            if (hour > this.workdayEndHour || (hour === this.workdayEndHour && minute > this.workdayEndMinute)) {
                last.setHours(this.workdayEndHour, this.workdayEndMinute, 0, 0);
                return last;
            }

            // Если до начала рабочего дня — последний рабочий момент вчера (или последний рабочий день) в конце рабочего дня
            if (hour < this.workdayStartHour) {
                do {
                    last.setDate(last.getDate() - 1);
                } while (this.isNonWorkingDay(last)); // если вчера тоже выходной/праздник — отматываем дальше

                last.setHours(this.workdayEndHour, this.workdayEndMinute, 0, 0);
                return last;
            }

            return last;
        },

        /**
         * Количество "рабочих" секунд между двумя датами:
         * учитываются только интервалы [workdayStart; workdayEnd] и НЕ праздники.
         * Выходные тут не режу, только то, что у тебя в this.yearHolidays.
         */
        getWorkingSecondsBetween: function(startDate, endDate) {
            var start = new Date(startDate.getTime());
            var end   = new Date(endDate.getTime());

            if (end <= start) {
                return 0;
            }

            var totalSec = 0;

            // День начала и конца (обнулённое время)
            var day    = new Date(start.getFullYear(), start.getMonth(), start.getDate(), 0, 0, 0, 0);
            var endDay = new Date(end.getFullYear(), end.getMonth(), end.getDate(), 0, 0, 0, 0);

            while (day <= endDay) {
                // Праздник/выходной = целиком нерабочий
                if (!this.isNonWorkingDay(day)) {
                    var workStart = new Date(
                        day.getFullYear(), day.getMonth(), day.getDate(),
                        this.workdayStartHour, this.workdayStartMinute, 0, 0
                    );
                    var workEnd = new Date(
                        day.getFullYear(), day.getMonth(), day.getDate(),
                        this.workdayEndHour, this.workdayEndMinute, 0, 0
                    );

                    // Пересечение рабочего интервала дня с [start, end]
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

                // следующий день
                day.setDate(day.getDate() + 1);
            }


            return totalSec;
        },


        kanbanOnFirstLoad: function(){
            let self = this;
            let slaData = this.firstLoadTickets;

            this.kanbanTimerJs = setInterval(function(){
                let result = self.setKanbanItemsByJs();
                if(result) {
                    clearInterval(self.kanbanTimerJs);
                    self.kanbanTimerJs = null;
                    self._isFirstLoad = false;
                }
            }, 200);
            this.setSlaTimer();
        },
        setSlaTimer: function(){
            let self = this;
            this.setSlaTimer = setInterval(function(){
                self.setKanbanItemsByJs();
            }, (this._timerUpdatePeriode * 1000));
        },
        setKanbanItemsByJs: function(){
            let itemIDs = this.getItemIDs();
            this._itemIDs = itemIDs;
            if(itemIDs.length > 0){
                let addItemIDs = [];
                for (let i = 0; i < itemIDs.length; i++) {
                    let itemId = itemIDs[i];
                    if(typeof this.slaTimerData[itemId] !== 'undefined'){
                        let slaTimerData = this.slaTimerData[itemId];
                        let objTimerContainer = BX('hfs-sla-timer-' + itemId);
                        if(typeof objTimerContainer !== 'undefined' && objTimerContainer !== null){
                            let timer = this.getSlaTimer(itemId);
                            let achtung = this.checkByAchtung(slaTimerData);
                            if(achtung.sources) {
                                if(!$(objTimerContainer).hasClass('hfs-wait-ajax'))
                                    this.setAchtung(itemId, achtung.achtungColor);
                            }
                            else {
                                this.removeAchtung(itemId);
                            }
                            if(!$(objTimerContainer).hasClass('hfs-wait-ajax'))
                                $(objTimerContainer).html(timer);
                        }
                    }
                    else{
                        addItemIDs.push(itemId);
                    }
                }
                if(addItemIDs.length > 0){
                    this.addItemIDs = addItemIDs;
                    this.isAddItems = true;
                    //todo: собрать отсутствующиие данные через ajax
                    // console.log('setKanbanItemsByJs(): this.addItemIDs');
                    // console.log(this.addItemIDs);
                }
                return true;
            }
            return false;
        },
        removeAchtung: function(itemId){
            let objTimerContainer = BX('hfs-sla-timer-' + itemId);
            if(typeof objTimerContainer === 'undefined' || objTimerContainer === null)
                return;
            $(objTimerContainer).removeClass('hfs-timer-achtung-green');
            $(objTimerContainer).removeClass('hfs-timer-achtung-yellow');
            $(objTimerContainer).removeClass('hfs-timer-achtung-red');
        },
        setAchtung: function(itemId, achtungColor){
            let objTimerContainer = BX('hfs-sla-timer-' + itemId);
            if(typeof objTimerContainer === 'undefined' || objTimerContainer === null)
                return;
            this.removeAchtung(itemId);
            switch (achtungColor) {
                case 'green':
                    $(objTimerContainer).addClass('hfs-timer-achtung-green');
                    break;
                case 'yellow':
                    $(objTimerContainer).addClass('hfs-timer-achtung-yellow');
                    break;
                case 'red':
                    $(objTimerContainer).addClass('hfs-timer-achtung-red');
                    break;
                default:
                    return;
            }
        },
        removeSlaTimer: function(itemId){
            let objTimerContainer = BX('hfs-sla-timer-' + itemId);
            if(typeof objTimerContainer === 'undefined' || objTimerContainer === null)
                return;

            let obj = BX('hfs-sla-timer-value-' + itemId);
            $(obj).html(BX.message('CRM_TICKET_SLA_TIME_CALCULATE'));
        },
        setWaitAjax: function(itemId){
            let objTimerContainer = BX('hfs-sla-timer-' + itemId);
            if(typeof objTimerContainer === 'undefined' || objTimerContainer === null)
                return;
            $(objTimerContainer).addClass('hfs-wait-ajax');
        },
        removeWaitAjax: function(itemId){
            let objTimerContainer = BX('hfs-sla-timer-' + itemId);
            if(typeof objTimerContainer === 'undefined' || objTimerContainer === null)
                return;
            $(objTimerContainer).removeClass('hfs-wait-ajax');
        },
        getStageIDs: function(){
            let itemsIDs = [];
            let kanbanItems = BX.findChildrenByClassName(document, this._htmlClassKanbanStageColumn, true);
            for (let cardIndex in kanbanItems) {
                let obj = kanbanItems[cardIndex];
                let itemId = BX.data(obj,'id');
                itemsIDs.push(itemId);
            }
            return itemsIDs;
        },
        getItemIDs: function(){
            let itemsIDs = [];
            let kanbanItems = BX.findChildrenByClassName(document, this._htmlClassKanbanItem, true);
            for (let cardIndex in kanbanItems) {
                let item = kanbanItems[cardIndex];
                let itemId = parseInt(BX.data(item,'id'));
                if(itemId>0) {
                    // добавляем в элемент канбана container таймера
                    this.setSlaTimerContainer(itemId, item);
                    itemsIDs.push(itemId);
                }
            }
            return itemsIDs;
        },
        setSlaTimerData: function (){
            let items = {};
            let slaData = this.firstLoadTickets;
            let qty = 0;
            for(let index in slaData){
                let stageId = index;
                let stageItems = slaData[index];
                for(let i in stageItems){
                    let itemId = i;
                    items[itemId] = stageItems[itemId];
                    qty++;
                }
            }
            this.slaTimerData = items;
            return qty > 0
        },
        setSlaTimerContainer: function(itemId, item){
            let objTimerContainer = BX('hfs-sla-timer-' + itemId);
            if(typeof objTimerContainer === 'undefined' || objTimerContainer === null){

                // Место вставки в канбан, перед: '.crm-kanban-item-title'
                let objPlacement = BX.findChildByClassName(item, this._htmlClassTimerPlacement, true);
                BX.insertAfter(BX.create('div', {
                    attrs: {
                        className: 'crm-kanban-item-fields',
                        id: 'hfs-sla-timer-' + itemId
                    },
                }), objPlacement);
            }
        },
        getSlaTimer: function(itemId){
            let itemData = this.slaTimerData[itemId];
            if(typeof itemData === 'undefined' || itemData === null)
                return;
            let itemLifeTime = this.getLifeTime(itemData);
            let itemSlaTime = this.getSlaTime(itemData);
            return BX.create({
                tag: 'div',
                props: {
                    className: "crm-kanban-item-fields-item hfs-ticket-sla-kanban-container"
                },
                children: [
                    BX.create({
                        tag: 'div',
                        props: {
                            className: "crm-kanban-item-fields-item-title"
                        },
                        children: [
                            BX.create({
                                tag: 'div',
                                props: {
                                    className: "crm-kanban-item-fields-item-title-text hfs-sla-timer"
                                },
                                children: [
                                    BX.create({
                                        tag: 'span',
                                        props: {
                                            className: "hfs-ticket-sla-kanban-timer-title"
                                        },
                                        text: 'Общее время: '
                                    }),
                                    BX.create({
                                        tag: 'span',
                                        props: {
                                            className: "hfs-ticket-sla-kanban-timer-value"
                                        },
                                        text: itemLifeTime
                                    }),
                                ]
                            }),
                        ]
                    }),
                    BX.create({
                        tag: 'div',
                        props: {
                            className: "crm-kanban-item-fields-item-title"
                        },
                        children: [
                            BX.create({
                                tag: 'div',
                                props: {
                                    className: "crm-kanban-item-fields-item-title-text"
                                },
                                children: [
                                    BX.create({
                                        tag: 'span',
                                        props: {
                                            className: "hfs-ticket-sla-kanban-timer-title"
                                        },
                                        text: 'SLA: осталось '
                                    }),
                                    BX.create({
                                        tag: 'span',
                                        props: {
                                            className: "hfs-ticket-sla-kanban-timer-value",
                                            id: 'hfs-sla-timer-value-' + itemId,
                                        },
                                        text: itemSlaTime
                                    }),
                                ]
                            }),
                        ]
                    }),
                ]
            });
        },
        getLifeTime: function(itemData){
            let created = new Date(itemData['CREATED_TIME']);
            if (isNaN(created.getTime())) {
                return '';
            }

            // Берём не "реальное сейчас", а последний рабочий момент
            let endWorking = this.getWorkingNow();

            // Если тикет создан позже последнего рабочего момента — ещё ни секунды рабочего времени
            if (endWorking <= created) {
                return '0' + BX.message('CRM_TICKET_SLA_H') + ' ' +
                    '00 ' + BX.message('CRM_TICKET_SLA_MIN');
            }

            // Считаем только рабочие секунды между CREATED_TIME и endWorking
            let workedSec = this.getWorkingSecondsBetween(created, endWorking);

            // Переводим в минуты/часы БЕЗ дней
            let totalMinutes = Math.floor(workedSec / 60);
            let hours   = Math.floor(totalMinutes / 60);   // тут может быть 5, 50, 150 часов – как есть
            let minutes = totalMinutes % 60;

            // Подпилим минуты до двух знаков (09, 05 и т.д.)
            let minutesStr = (minutes < 10 ? '0' : '') + minutes;

            return hours + BX.message('CRM_TICKET_SLA_H') + ' ' +
                minutesStr + ' ' + BX.message('CRM_TICKET_SLA_MIN');
        },



        /**
         * Возвращает оставшееся SLA-время в секундах.
         *
         * fullSlaSec = SLA_DEADLINE - MOVED_TIME (в секундах)
         * workedSec  = max(0, workingNow - MOVED_TIME), но не больше fullSlaSec
         * remaining  = max(0, fullSlaSec - workedSec)
         *
         * При входе в стадию после конца рабочего дня:
         *   workingNow (20:00) < movedTime (20:22) → workedSec = 0 → остаётся полный SLA.
         */
        getRemainingSlaSeconds: function(itemData) {
            let movedTime   = new Date(itemData['MOVED_TIME']);
            let now = new Date();
            let slaDeadline = new Date(itemData['SLA_DEADLINE']);
            let slaDeadlineRealTime = new Date(itemData['SLA_DEADLINE_REAL_TIME']);

            function isSameDay(a, b) {
                return a.getFullYear() === b.getFullYear()
                    && a.getMonth() === b.getMonth()
                    && a.getDate() === b.getDate();
            }

            let deadline;

            if (!isNaN(+slaDeadlineRealTime) && isSameDay(slaDeadlineRealTime, now)) {
                // Если REAL дедлайн приходится на сегодняшний день
                deadline = slaDeadlineRealTime;
            } else {
                deadline = slaDeadline;
            }

            let workingNow  = this.getWorkingNow();

            // Если даты некорректные — fallback на старое поведение
            if (isNaN(movedTime.getTime()) || isNaN(deadline.getTime())) {
                let diffFallback = Math.max(0, deadline - workingNow);
                return Math.floor(diffFallback / 1000);
            }

            // Полное SLA в секундах (что сервер заложил между MOVED_TIME и DEADLINE)
            let fullSlaSec = Math.max(0, Math.floor((deadline - movedTime) / 1000));

            // Если "рабочее сейчас" раньше входа в стадию — SLA ещё не началось
            if (workingNow <= movedTime) {
                return fullSlaSec;
            }

            // Отработанное рабочее время в секундах
            let workedSec = Math.floor((workingNow - movedTime) / 1000);
            if (workedSec < 0) {
                workedSec = 0;
            }
            if (workedSec > fullSlaSec) {
                workedSec = fullSlaSec;
            }

            let remaining = fullSlaSec - workedSec;
            if (remaining < 0) {
                remaining = 0;
            }

            return remaining;
        },

        getSlaTime: function(itemData){
            let remainingSec = this.getRemainingSlaSeconds(itemData);

            let days = Math.floor(remainingSec / (60 * 60 * 24));
            let hours = Math.floor((remainingSec / (60 * 60)) % 24);
            let minutes = Math.floor((remainingSec / 60) % 60);
            let seconds = Math.floor(remainingSec % 60);

            let seconds0 = '' + seconds;
            if(seconds < 10) {
                seconds0 = '0' + seconds;
            }
            let minutes0 = '' + minutes;
            if(minutes < 10) {
                minutes0 = '0' + minutes;
            }
            if(days <= 0) {
                return hours + BX.message('CRM_TICKET_SLA_H') + ' '
                    + minutes0 + ' ' + BX.message('CRM_TICKET_SLA_MIN') + ' '
                    + seconds0 + ' ' + BX.message('CRM_TICKET_SLA_SEC');
            }

            return days + BX.message('CRM_TICKET_SLA_D') + ' '
                + hours + BX.message('CRM_TICKET_SLA_H') + ' '
                + minutes0 +  BX.message('CRM_TICKET_SLA_MIN');

        },

        checkByAchtung: function(itemData){
            // full SLA в секундах
            let movedTime   = new Date(itemData['MOVED_TIME']);
            let now = new Date();
            let slaDeadline = new Date(itemData['SLA_DEADLINE']);
            let slaDeadlineRealTime = new Date(itemData['SLA_DEADLINE_REAL_TIME']);

            function isSameDay(a, b) {
                return a.getFullYear() === b.getFullYear()
                    && a.getMonth() === b.getMonth()
                    && a.getDate() === b.getDate();
            }

            let deadline;

            if (!isNaN(+slaDeadlineRealTime) && isSameDay(slaDeadlineRealTime, now)) {
                // Если REAL дедлайн приходится на сегодняшний день
                deadline = slaDeadlineRealTime;
            } else {
                deadline = slaDeadline;
            }

            if (isNaN(movedTime.getTime()) || isNaN(deadline.getTime())) {
                return { sources: false, achtungColor: 'green' };
            }

            let fullSlaSec = Math.max(0, Math.floor((deadline - movedTime) / 1000));
            if (fullSlaSec <= 0) {
                return { sources: true, achtungColor: 'red' };
            }

            let remainingSec = this.getRemainingSlaSeconds(itemData);

            let ratio = remainingSec / fullSlaSec;

            let sources = true;
            let achtungColor = 'green';
            if (ratio <= this.achtungYellow && ratio > this.achtungRed) {
                achtungColor = 'yellow';
            }
            else if (ratio <= this.achtungRed) {
                achtungColor = 'red';
            }
            return {
                sources: sources,
                achtungColor: achtungColor,
            };
        },
        handlerKanbanGridAddItem:function(event){
            let self = this;
            let itemId = parseInt(event.data.id);
            setTimeout(function(){
                let obj = $('.main-kanban-item[data-id="' + itemId + '"]');
                let checkObj = $(obj).data('id');
                if(typeof checkObj === 'undefined' || checkObj === null) {
                    self.handlerKanbanGridAddItem(event);
                }
                else{
                    self.setKanbanItemsByJs();

                }
            }, 200);
        },
        handlerKanbanGridOnItemMoved: function(event){
            let self = this;
            let itemId = parseInt(event.id);
            let stageId = (event.columnId);
            //this.removeAchtung(itemId);
            this.setAchtung(itemId, 'green');
            this.removeSlaTimer(itemId);
            this.setWaitAjax(itemId);
            if(typeof this.slaTimerData[itemId] === 'undefined' || this.slaTimerData[itemId] === null)
                return;

            let currentStageId = this.slaTimerData[itemId]['STAGE_ID'];
            setTimeout(function(){
                if(currentStageId === stageId) {
                    self.handlerKanbanGridOnItemMoved(event);
                }
                else{
                    self.setKanbanGridOnItemMoved(itemId);
                }
            }, 200);

        },
        setKanbanGridOnItemMoved: function(itemId){
            if(itemId > 0) {
                let postData = {
                    'MODE': 'ON_ITEM_MOVED',
                    'OWNER_TYPE': this.getSetting('ownerType', ''),
                    'VIEW_TYPE': this.getSetting('viewType', ''),
                    'PERMISSION_ENTITY_TYPE': this.getSetting('permissionEntityType', ''),
                    'sessId': this.getSetting('sessId', ''),
                    'itemId': itemId,
                    'categoryId': this.getSetting('categoryId'),
                };

                BX.ajax({
                    'url': this._serviceUrl,
                    'method': "POST",
                    'dataType': "json",
                    'data': postData,
                    onsuccess: BX.delegate(this._onActionRequestSuccess, this),
                    onfailure: BX.delegate(this._onActionRequestFailure, this)
                });
            }
        },
        _onActionRequestSuccess:function(data){

            if (data.ERROR) {
                this.error(data);
                return;
            }
            switch (data['POST']['MODE'])
            {
                case 'ON_ITEM_MOVED':
                    let itemId = data ['RESULT']['itemId'];
                    this.slaTimerData[itemId] = data ['RESULT']['slaTimerData'][itemId];
                    this.removeWaitAjax(itemId);
                    this.setKanbanItemsByJs();
                    break;
                default:
                    data.ERROR = "JS_MODE_NOT_FOUND" + ' ' + data['POST']['MODE'];
                    this.error(data);
                    break;
            }
        },
        _onActionRequestFailure:function(data) {
            console.log('dataFailure');
            console.log(data);
        },
        error: function (data){
            console.log('Error');
            console.log(data);
        },
    };
    BX.HfsCustomizationTicketKanbanSLA.create = function (id, config){
        let self = new BX.HfsCustomizationTicketKanbanSLA();
        self.initialize(id, config);
        return self;
    };
}
