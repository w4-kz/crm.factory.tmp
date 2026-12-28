BX.namespace("BX");
if (typeof(BX.HfsCustomizationUserAccount) === "undefined") {
    BX.HfsCustomizationUserAccount = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this.isAdmin = false;
        this.userId = 0;
        this.userAccountId = 0;
        this.objWorkInfo = null;
    };
    BX.HfsCustomizationUserAccount.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            this.isAdmin = this.getSetting('isAdmin', false);
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsCustomizationUserAccount: could not find service URL.';
            }
            this.userId = parseInt(this.getSetting('userId', 0));
            this.userAccountId = parseInt(this.getSetting('userAccountId', 0));

            this.setWorkInfo();
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },
        setWorkInfo: function () {
            let self = this;
            let objTarget = $('#intranet-user-profile_container');
            if(typeof objTarget === 'undefined')
                return;

            let workInfo = this.getSetting('workInfo', []);
            if (this.userId !== this.userAccountId){
                workInfo = workInfo.filter(item => item.name !== 'UF_USR_PERSONAL_NUM');
            }
            let items = [];
            for (let i = 0; i < workInfo.length; i++) {
                let el = workInfo[i];

                let val = el['value'];
                if(el['name'] === 'UF_USR_VACATION_DAYS_FOR_YEAR') {
                    val = BX.message(el['name'] + '_VALUE_1')
                        //+ el['value']
                        + " " + 14
                        + " " + BX.message(el['name'] + '_VALUE_2')
                        + " " + this.getHiringDate()
                        + " " + BX.message(el['name'] + '_VALUE_3');
                }
                else if(el['name'] === 'UF_USR_WORK_COMPANY_DAYS') {
                    val = this.getWorkExperience();
                }

                let item = BX.create('div', {
                    attrs: {
                        class: 'ui-entity-editor-content-block ui-entity-editor-field-text'
                    },
                    children: [
                        BX.create('div', {
                            attrs: {
                                class: 'ui-entity-editor-block-before-action'
                            },
                        }),
                        BX.create('div', {
                            attrs: {
                                class: 'ui-entity-editor-block-title'
                            },
                            children: [
                                BX.create('label', {
                                    attrs: {
                                        class: 'ui-entity-editor-block-title-text'
                                    },
                                    html: BX.message(el['name'] + '_TITLE'),
                                })
                            ]
                        }),
                        BX.create('div', {
                            attrs: {
                                class: 'ui-entity-editor-content-block'
                            },
                            children: [
                                BX.create('span', {
                                    attrs: {
                                        class: 'fields text field-wrap'
                                    },
                                    children: [
                                        BX.create('span', {
                                            attrs: {
                                                class: 'fields field-item'
                                            },
                                            // html: el['value'],
                                            html: val,
                                        })
                                    ],
                                })
                            ]
                        })
                    ]
                });
                items.push(item);
            }
            let obj = BX.create('div', {
                attrs: {
                    class: 'intranet-user-profile-container'
                },
                children: [
                    BX.create('div', {
                        attrs: {
                            class: 'intranet-user-profile-container-header'
                        },
                        children: [
                            BX.create('div', {
                                attrs: {
                                    class: 'intranet-user-profile-container-title'
                                },

                                children: [
                                    BX.create('span', {
                                        attrs: {
                                            class: 'hfs-user-account-work-info-title'
                                        },
                                        html: BX.message('HFS_USER_ACCOUNT_WORK_INFO'),
                                    }),
                                    BX.create('span', {
                                        attrs: {
                                            class: 'hfs-user-account-work-info-actual-date'
                                        },
                                        html: 'Актуальность данных: ' + this.getActualDate(),
                                    }),
                                ]
                            }),
                            BX.create('div', {
                                attrs: {
                                    class: 'ui-entity-editor-header-actions'
                                },
                                children: [
                                    BX.create('span', {
                                        attrs: {
                                            id: 'hfs-user-account-work-info-update',
                                            class: 'ui-entity-editor-header-edit-lnk'
                                        },
                                        html: BX.message('HFS_USER_ACCOUNT_WORK_INFO_UPDATE'),
                                        events: {
                                            click: function () {
                                                self.handleUpdate(this);
                                            }
                                        }
                                    }),
                                ]
                            }),
                        ]
                    }),
                    BX.create('div', {
                        attrs: {
                            class: 'intranet-user-profile-container-body'
                        },
                        children: items
                    }),
                ]
            });
            if(this.objWorkInfo === null) {
                this.objWorkInfo = obj;
                $(objTarget).after(this.objWorkInfo);
            }
            else{
                $(this.objWorkInfo).replaceWith(obj);
                this.objWorkInfo = obj;
            }
        },
        getWorkInfoValue: function(name){
            let workInfo = this.getSetting('workInfo', []);
            for(let i = 0; i < workInfo.length; i++){
                if(workInfo[i]['name'] === name)
                    return workInfo[i]['value'];
            }
            return 'false';
        },
        getTabNum: function(){
            return this.getWorkInfoValue('UF_USR_PERSONAL_NUM');
        },
        getHiringDate: function(){
            let dateString = this.getWorkInfoValue('UF_USR_HIRING_DATE');
            if(dateString !== 'false') {
                let parts = dateString.split('.');
                let d0 = (parts[0]);
                let m0 = (parts[1]);

                let d = parseInt(parts[0]);
                let m = parseInt(parts[1]);

                let currentD = new Date().getDate();
                let currentM = new Date().getMonth() + 1; // +1, так как 0-11
                let currentY = new Date().getFullYear();

                if(currentM < m)
                    return d0 + '.' + m0 + '.' + currentY;
                else if(currentM === m && currentD < d)
                    return d0 + '.' + m0 + '.' + currentY;
                else return d0 + '.' + m0 + '.' + (currentY +1);
            }
            else return '';
        },
        getWorkExperience: function(){
            let totalDays = parseInt(this.getWorkInfoValue('UF_USR_WORK_COMPANY_DAYS'));
            let years = Math.floor(totalDays / 365.25);
            let months = Math.floor((totalDays % 365.25) / 30.44);

            let yStr = 'лет';
            if(years === 1)
                yStr = 'год';
            else if(years > 1 && years <= 4)
                yStr = 'года';

            let mStr = 'месяцев';
            if(months === 1)
                mStr = 'месяц';
            else if(months > 1 && months <= 4)
                mStr = 'месяца';

            if ( years === 0 && months === 0)
                return `${totalDays} дней`;
            else if ( years === 0 && months > 0)
                return `${months} ${mStr}`;

            return `${years} ${yStr} ${months} ${mStr}`;
        },
        getActualDate: function(){
            return this.getWorkInfoValue('UF_USR_SYNC_DATE_1C');
        },
        handleUpdate: function(e){

            let tabNum = this.getTabNum();
            if(tabNum === 'false') {
                alert('У сотрудника (ID: ' + this.userAccountId + ' ) не установлен Табельный номер. \n Обратитесь в HR.');
                return;
            }
            BX.showWait(e);
            let postData = {
                'MODE': 'UPDATE_USER_ACCOUNT',
                'sessId': this.getSetting('sessId', ''),
                'userId': parseInt(this.getSetting('userId', 0)),
                'userAccountId': this.getSetting('userAccountId'),
                'tabNum': this.getTabNum(),
            };

            BX.ajax({
                'url': this._serviceUrl,
                'method': "POST",
                'dataType': "json",
                'data': postData,
                onsuccess: BX.delegate(this._onActionRequestSuccess, this),
                onfailure: BX.delegate(this._onActionRequestFailure, this)
            });
        },
        _onActionRequestSuccess:function(data){

            if (data.ERROR) {
                this.error(data);
                return;
            }
            switch (data['POST']['MODE'])
            {
                case 'UPDATE_USER_ACCOUNT':
                    if(data['RESULT']['ERROR']){
                        this.error(data);
                        return;
                    }
                    if(data['RESULT']['success']){
                        this.setSetting('workInfo', data['RESULT']['workInfo']);
                        this.setWorkInfo();
                        BX.closeWait();
                    }
                    else{
                        BX.closeWait();
                        alert(BX.message(data['RESULT']['error']))
                    }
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
    BX.HfsCustomizationUserAccount.create = function (id, config){
        let self = new BX.HfsCustomizationUserAccount();
        self.initialize(id, config);
        return self;
    };
}