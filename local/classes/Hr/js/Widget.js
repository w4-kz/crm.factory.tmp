BX.namespace("BX");
if (typeof(BX.NssHrWidget) === "undefined") {
    BX.NssHrWidget = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this._htmlSidebarContainerId = 'sidebar';
        this._htmlWidgetTasksClass = 'sidebar-widget-tasks';
        this._htmlWidgetId = 'nss-widget-hr';
        //this.eventNames = ['VACANCY', 'DOCS', 'LAYOFF', 'WORKPLACE'];
        this.eventNames = ['VACANCY'];
        this._isShowBySidePanel = true; // true|false (Show by SidePanel | Show Form on the page)
        this.isDev = false;

    };
    BX.NssHrWidget.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.NssHrWidget: could not find service URL.';
            }
            this.isDev = this.getSetting('isDev', false);
            this.setWidget();
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },
        setWidget: function(){
            let id = this._htmlWidgetId;
            let obj = this.findWidgetTasks();
            if(typeof obj !== 'undefined')
            {
                let content = [];
                for(let i = 0; i < this.eventNames.length; i++){
                    let eventName = this.eventNames[i];
                    let item = BX.create({
                        tag: 'div',
                        props: {
                            className: "w4a-sidebar-widget-item"
                        },
                        children: [
                            BX.create({
                                tag: 'span',
                                props: {
                                    className: "w4a-task-item-text"
                                },

                                text: BX.message('HR_WIDGET_ITEM_' + eventName),
                            }),
                            BX.create({
                                tag: 'span',
                                props: {
                                    className: "w4a-plus-icon"
                                },
                                dataset: {
                                    event: eventName
                                },
                                text: "+",
                                events: {
                                    click: BX.proxy(this.handleCreateTask, this)
                                },
                            }),
                        ]
                    });
                    content.push(item);
                }
                content.push(
                    BX.create({
                        tag: 'div',
                        props: {
                            className: 'w4a-sidebar-widget-link-wrap'
                        },
                        children: [
                            BX.create({
                                tag: 'a',
                                props: {
                                    className: 'w4a-sidebar-widget-link',
                                    href: 'https://crm.halykmarket.com/bitrix/tools/disk/focus.php?folderId=19135&action=openFolderList&ncc=1',
                                    target: '_blank'
                                },
                                text: BX.message('HR_WIDGET_HR_DOCUMENT'),
                            })
                        ]
                    })
                );
                BX.insertBefore(BX.create('div', {
                    attrs: {
                        className: 'sidebar-widget sidebar-widget-tasks',
                        id: id
                    },
                    children: [
                        BX.create({
                            tag:'div',
                            props: {
                                className: "sidebar-widget-top w4a-sidebar-widget-top"
                            },
                            children: [
                                BX.create({
                                    tag: 'div',
                                    props: {
                                        className: "sidebar-widget-top-title"
                                    },

                                    text: BX.message('HR_WIDGET_TITLE'),
                                }),

                            ]
                        }),
                        BX.create({
                            tag: 'div',
                            props: {
                                className: "sidebar-widget-content"
                            },
                            children: content,
                        })
                    ]
                }), obj);
            }
        },
        findWidgetTasks: function (){
            let obj = BX.findChildrenByClassName(
                BX(this._htmlSidebarContainerId), this._htmlWidgetTasksClass, true
            );
            return obj[0];
        },
        handleCreateTask: function (event){
            let objTarget = event.target;
            let eventName = BX.data(objTarget,'event');
            if(this._isShowBySidePanel)
                this.ShowRequestFormBySidePanel(eventName);
            else {
                this.ShowRequestForm(eventName);
            }
        },
        ShowRequestForm: function (eventName) {
            /** code for form on the page */
            alert(BX.message('HR_WIDGET_UNDER_CONSTRUCTION'));
            return false;
            //let iconName = this.getIconName(eventName);
            /*let result = false;
            if(iconName !== false){
                result = true;
                switch ( eventName){
                    case '1C':
                    case 'IT':
                        BX.Socialnetwork.Livefeed.PostFormTabs.getInstance().getLists();
                        setTimeout(function(){
                            let obj = $('#menu-popup-lists');
                            $(obj).hide();
                        },100);
                        setTimeout(function(){
                            let obj = $('#menu-popup-lists .menu-popup-item.feed-add-post-form-lists.feed-add-post-form-lists-item');
                            for (let i = 0; i < obj.length; i++){
                                let oIcons = $(obj[i]).find('.menu-popup-item-icon img');
                                let src = $(oIcons[0]).attr('src');
                                let pos = src.search(iconName);
                                if(pos > -1){
                                    $(obj[i]).click();
                                }
                            }
                        }, 200);
                        break;
                    default:
                        let mes = BX.message('HR_WIDGET_UNDER_CONSTRUCTION');
                        alert(mes);
                        result = false;
                        break;
                }
            }
            return result;*/
        },
        // Заготовка для открытия формы в SidePanel
        ShowRequestFormBySidePanel: function (eventName) {
            if(!this.isDev) {
                if(eventName !== 'VACANCY') {
                    alert(BX.message('HR_WIDGET_UNDER_CONSTRUCTION'));
                    return false;
                }
            }
            BX.SidePanel.Instance.open(
                "/local/page/hr/?IFRAME=Y",
                {
                    requestMethod: "post",
                    title: BX.message('HR_WIDGET_ITEM_' + eventName),
                    allowChangeTitle: true,
                    requestParams: { // post-параметры
                        eventName: eventName,
                        title: BX.message('HR_WIDGET_ITEM_' + eventName),
                    },
                    // width: 500, //#todo: change to 400
                    cacheable: false,
                    allowChangeHistory: false,
                }
            );
            return true;
        },
    };
    BX.NssHrWidget.create = function (id, config){
        let self = new BX.NssHrWidget();
        self.initialize(id, config);
        return self;
    };
}