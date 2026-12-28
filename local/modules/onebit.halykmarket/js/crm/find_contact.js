BX.namespace("BX.OneBIt.HalykMarket.FindContact");

BX.OneBIt.HalykMarket.FindContact = (function() {

    var FindContact = function (parameters) {

        this.serachInput = null;
        this.serachClearBtn = null;
        this.resultContainer = null;
        this.popup = null;

        this.assetsPath = parameters.assetsPath ?? null;
        this.ajaxPath = parameters.ajaxPath ?? null;

        this.isLoading = false;
        this.isCreating = false;

        this.init();
    }

    FindContact.prototype =
    {
        init: function() {

            this.renderPopup();

            $('#crm_client_find_popup').on('click', () => {

                this.showPopup();
            });
        },

        renderPopup: function() {

            var _this = this;

            this.serachInput = BX.create('input', {
                attrs: {
                    className: 'ui-ctl-element',
                    type: 'text'
                },
                events: {
                    input: function() {
                        
                        _this.removeInputWarning();
                    }
                }
            });

            this.serachClearBtn = BX.create('button', {
                attrs: {
                    className: 'ui-ctl-after ui-ctl-icon-clear',
                },
                events: {
                    click: function() {
                        
                        _this.clearSearchInput();
                    }
                }
            });

            this.resultContainer = BX.create('div', {
                attrs: {
                    class: 'client-find-popup-content-block client-find-result-container',
                },
                text: ''
            });

            var content = BX.create('div', {
                attrs: {
                    class: 'client-find-popup-content-block'
                },
                children: [
                    BX.create('div', {
                        attrs: {
                            class: 'client-find-popup-block-title'
                        },
                        children: [
                            BX.create('label', {
                                attrs: {
                                    class: 'client-find-popup-block-title'
                                },
                                text: BX.message('ONEBIT_HALYKMARKET_EVENTS_MAIN_FIND_CLIENT_POPUP_ORDER_NUMBER_LABEL')
                            }),
                        ]
                    }),
                    BX.create('div', {
                        attrs: {
                            class: 'client-find-popup-content-block'
                        },
                        children: [
                            BX.create('div', {
                                attrs: {
                                    className: 'ui-ctl ui-ctl-textbox ui-ctl-before-icon ui-ctl-after-icon ui-ctl-contact-find-inpt',
                                },
                                children: [
                                    BX.create('div', {
                                        attrs: {
                                            className: 'ui-ctl-before ui-ctl-icon-search',
                                        },
                                    }),
                                    this.serachClearBtn,
                                    this.serachInput
                                ]
                            }),
                            this.resultContainer
                        ]
                    }),
                    
                ]
            })

            this.popup = BX.PopupWindowManager.create("crm-find-contact", null, {
                content: content,
                width: 430,
                height: 400,
                zIndex: 10000,
                closeIcon: {
                    opacity: 1
                },
                titleBar: BX.message('ONEBIT_HALYKMARKET_EVENTS_MAIN_FIND_CLIENT_BTN'),
                closeByEsc: true,
                darkMode: false,
                autoHide: true,
                draggable: true,
                resizable: false,
                min_height: 350,
                min_width: 400,
                lightShadow: true,
                angle: false,
                overlay: {
                    backgroundColor: 'black',
                    opacity: 10
                }, 
                buttons: [
                    new BX.PopupWindowButton({
                        text: BX.message('ONEBIT_HALYKMARKET_EVENTS_MAIN_FIND_CLIENT_POPUP_FIND_BTN'),
                        id: 'save-btn',
                        className: 'ui-btn ui-btn-primary',
                        events: {
                            click: function() {
                                _this.findContact();
                            }
                        }
                    }),
                    new BX.PopupWindowButton({
                        text: BX.message('ONEBIT_HALYKMARKET_EVENTS_MAIN_FIND_CLIENT_POPUP_CLOSE_BTN'),
                        id: 'close-btn',
                        className: 'ui-btn ui-btn-light-border',
                        events: {
                            click: function() {
                                this.popupWindow.close();
                            }
                        }
                    }),
                ],
                events: {
                    onAfterShow: (e) => {
                        
                        let popup = e.target;

                        document.addEventListener("keydown", function handler(e)
                        {
                            if (e.key === "Enter")
                            {
                                let btn = popup.buttons.find(b => b.id === "save-btn");
                                if (btn) {
                                    btn.buttonNode.click();
                                }
                                e.preventDefault();
                            }
                        }, { once: false });
                    }
                }
            });
        },

        findContact: function() {

            if (this.isLoading) return;

            var _this = this;

            if (!this.serachInput || !this.resultContainer || !this.ajaxPath) return;

            this.emptyResultContainer();

            $(this.serachInput).parent().removeClass('ui-ctl-warning');

            orderNumber = $(this.serachInput).val();
            
            if (!orderNumber) {
                $(this.serachInput).parent().addClass('ui-ctl-warning');
                return;
            }

            this.setLoading(true);
            this.placeLoader();

            BX.ajax({   
                url: this.ajaxPath + '?action=findContacts&orderNumber=' + orderNumber + '&sessid=' + BX.bitrix_sessid(),
                data: {},
                method: 'GET',
                dataType: 'json',
                timeout: 200,
                async: true,
                processData: true,
                scriptsRunFirst: true,
                emulateOnload: true,
                start: true,
                cache: false,
                onsuccess: function(response) {

                    _this.setLoading(false);

                    var result = response.result ?? {};

                    var html = '';

                    if (result && response.success && !response.error)
                    {
                        if (result.client)
                        {
                            result.items.push({
                                'name': result.client.firstName,
                                'lastName': result.client.lastName,
                                'secondName': result.client.middleName,
                                'fullName': [result.client.firstName, result.client.middleName, result.client.lastName].filter(name => name).join(' '),
                                'iin': result.client.iin,
                                'phoneNumber': result.client.phoneNumber,
                                'create': true
                            });
                        }

                        if (result.items && result.items.length > 0)
                            html = _this.getRenderedContactList(result.items);
                        else
                            html = '<span class="content-crm-find-contact-error-msg">' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_NOT_FOUND') + '</span>';
                    }
                    else
                    {
                        if (response.message)
                            html = '<span class="content-crm-find-contact-error-msg">' + response.message + '</span>';
                        if (response.description)
                            html += '<span class="content-crm-find-contact-desc-msg">' + response.description + '</span>';
                    }
                    


                    _this.setResultContainer(html);
                },
                onfailure: function() {

                    _this.setLoading(false);
                    
                    _this.setResultContainer('<span class="content-crm-find-contact-error-msg">' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_REQUEST_ERR') + '</span>');
                }
            });
        },

        createContact: function(item, node) {

            if (this.isCreating) return;

            var _this = this;

            _this.isCreating = true;

            $(node).find('.content-crm-find-contact-list-item-addit').html('<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_IS_CREAING_LABEL') + '</span>');

            BX.ajax({   
                url: this.ajaxPath + '?action=createContact&sessid=' + BX.bitrix_sessid(),
                data: item,
                method: 'POST',
                dataType: 'json',
                timeout: 30,
                async: true,
                processData: true,
                scriptsRunFirst: true,
                emulateOnload: true,
                start: true,
                cache: false,
                onsuccess: function(response) {

                    _this.isCreating = false;

                    if (response.success && response.item)
                    {
                        html = _this.getRenderedContactList([response.item]);

                        var newItemNode = $(html).children()[0];

                        _this.appendContactNode(newItemNode);
                        $(node).remove();
                    }
                    else
                    {
                        $(node).find('.content-crm-find-contact-list-item-addit').html('<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_CREAING_ERROR_LABEL') + '</span>');

                        BX.UI.Notification.Center.notify({
                            content: response.message ?? BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_CREATE_NEW_ERR'),
                        });
                    }
                },
                onfailure: function() {

                    $(node).find('.content-crm-find-contact-list-item-addit').html('<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_CREAING_ERROR_LABEL') + '</span>');

                    _this.isCreating = false;
                    
                    _this.setResultContainer('<span class="content-crm-find-contact-error-msg">' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_REQUEST_ERR') + '</span>');
                }
            });
        },

        setLoading: function(value) {

            if (value) this.isLoading = true;
            else this.isLoading = false;
        },

        getRenderedContactList: function(items) {

            var _this = this;

            var containerNode = BX.create('div', {
                attrs: {
                    className: 'content-crm-find-contact-list-container'
                }
            });

            var html = '';

            items.forEach((item, index) => {

                var itemNode = BX.create('div', {
                    attrs: {
                        className: 'content-crm-find-contact-list-item' + (item.create || item.new ? ' item-create-new' : (item.findKey && item.findKey !== 'iin' ? ' item-warning' : ''))
                    },
                    events: {
                        click: function() {

                            if (item.create)
                                _this.createContact(item, this);
                            else
                                BX.SidePanel.Instance.open(item.url);
                        }
                    }
                })

                html += '<div class="content-crm-find-contact-list-item-icon">';

                if (item.create)
                    html += '<span class="contact-create-icon"></span>';
                else
                    html += '<span class="contact-avatar" style="background-image: url(\'' + (item.avatar ?? '/bitrix/images/crm/entity_provider_icons/contact.svg') + '\');"></span>';

                html += '</div>';

                html += '<div class="content-crm-find-contact-list-item-info">';
                html += '<span><b>' + item.fullName + '</b></span>';
                if (item.findKey && item.findKey !== 'iin') {
                    html += '<span><b>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_CONTACT_IIN_PREF') + '</b> ' + (item.iin ?? '') + '</span>';
                    html += '<span><b>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_CLIENT_IIN_PREF') + '</b> ' + (item.clientIin ?? '') + '</span>';
                }
                else
                    html += '<span><b>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_IIN_PREF') + '</b> ' + (item.iin ?? '') + '</span>';
                html += '</div>';


                html += '<div class="content-crm-find-contact-list-item-addit">';

                switch (item.findKey) {
                    case "iin":
                        html += '<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_FOUND_IIN_LABEL') + '</span>';
                        break;
                    case "phone":
                        html += '<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_FOUND_PHONE_LABEL') + (item.phoneNumber ? ' <span style="display: block; margin-top: 3px;"><b>' + item.phoneNumber + '</b></span>' : '') + '</span>';
                        break;
                    case "fullName":
                        html += '<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_FOUND_FIO_LABEL') + '</span>';
                        break;
                }

                if (item.create)
                    html += '<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_CREATE_NEW_LABEL') + '</span>';
                else if (item.new)
                    html += '<span>' + BX.message('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_JUST_CREATED_LABEL') + '</span>';

                
                html += '</div>';

                $(itemNode).html(html);
                $(containerNode).append(itemNode);

                html = '';
            });

            return containerNode;
        },

        placeLoader: function() {

            if (this.resultContainer)
            {
                $(this.resultContainer).html(this.assetsPath ? '<div style="width: 100%; height: 100%; text-align: center;"><img style="width: 100px;" src="'+this.assetsPath+'/images/round_spinner.svg"></div>' : '<h3>loading...</h3>');
            }
        },

        emptyResultContainer: function() {

            this.setResultContainer('');
        },

        setResultContainer: function(html) {

            if (this.resultContainer)
            {
                $(this.resultContainer).html(html);
            }
        },

        appendContactNode: function(html) {

            if (this.resultContainer && $(this.resultContainer).find('.content-crm-find-contact-list-container').length > 0)
            {
                $(this.resultContainer).find('.content-crm-find-contact-list-container').append(html);
            }
        },

        removeInputWarning: function() {

            if (this.serachInput)
                $(this.serachInput).parent().removeClass('ui-ctl-warning');
        },

        clearSearchInput: function() {

            if (this.serachInput)
                $(this.serachInput).val('');
        },

        showPopup: function() {

            if (this.popup)
                this.popup.show();
        },
    }
    
    return FindContact;
})();