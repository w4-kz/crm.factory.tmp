BX.namespace("BX.OneBIt.HalykMarket.OrdersTab");

BX.OneBIt.HalykMarket.OrdersTab = (function() {

    var OrdersTab = function (parameters) {

        console.log(parameters);

        this.assetsPath = parameters.assetsPath ?? null;
        this.ajaxPath = parameters.ajaxPath ?? null;

        this.entityType = parameters.entityType ?? null;
        this.entityId = parameters.entityId ?? null;

        this.bindFieldName = parameters.bindFieldName ?? '';
        this.bindFieldLabel = parameters.bindFieldLabel ?? '';

        this.bindingBtnNode = null;
        this.selectorDiolog = null;
        this.data = null;

        this.init();
    }

    OrdersTab.prototype =
    {
        init: function() {

            $(document).on('click','body .halyk-order-create-deal', (e) => {

                e.preventDefault();

                this.bindingBtnNode = e.target;
                const jsonString = this.bindingBtnNode.getAttribute("data-order");
                this.data = JSON.parse(jsonString);

                console.log(this.data);

                this.showOrderCreateDiolog();
            });
        },

        showOrderCreateDiolog: function() {

            const messageBox = new BX.UI.Dialogs.MessageBox(
                {
                    message: BX.message('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_CREATE_DIALOG_MESSAGE'),
                    title: BX.message('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_CREATE_DIALOG_TITLE'),
                    buttons: BX.UI.Dialogs.MessageBoxButtons.YES_NO_CANCEL,
                    yesCaption: BX.message('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_CREATE_DIALOG_CREATE_NEW_BTN'),
                    noCaption: BX.message('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_CREATE_DIALOG_BIND_EXISTING_BTN'),
                    cancelCaption: BX.message('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_CREATE_DIALOG_CANCEL_BTN'),
                    maxWidth: 600,
                    onYes: () => 
                    {
                        this.bindAction([]);

                        messageBox.close();
                    },
                    onNo: () => 
                    {
                        if (this.selectorDiolog)
                            this.selectorDiolog.show();
                    },
                    onCancel: function(messageBox) 
                    {
                        messageBox.close();
                    },
                }
            );

            if (messageBox.getYesButton() && messageBox.getYesButton().button)
                $(messageBox.getYesButton().button).addClass('ui-btn-icon-add');

            this.renderSelectorDialog(messageBox);

            if ($(messageBox.getPopupWindow().titleBar).children()[0])
                $(messageBox.getPopupWindow().titleBar).children()[0].appendChild(BX.UI.Hint.createNode(BX.message('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_BIND_POPUP_TITLEBAR_HINT_BTN').replace('#FIELD#', this.bindFieldLabel + ' [' + this.bindFieldName + ']')));

            messageBox.show();
        },

        renderSelectorDialog: function(messageBox) {

            var buttonNode = messageBox.getNoButton()

            const options = {
                targetNode: buttonNode.button,
                enableSearch: true,
                context: 'onebit.halykmarket',
                multiple: true,
                hideOnSelect: false,
                entities: [
                    {
                        id: 'onebit-halykmarket-deal',
                        dynamicLoad: true,
                        dynamicSearch: true,
                        searchable: true,
                    }
                ],
                events: {
                    'onHide': (event) => {

                        buttonNode.setDisabled(false);
                    },
                    'Item:onSelect': (event) => {

                        const dialog = event.getTarget();
                        const item = event.getData().item;
                        const items = dialog.getSelectedItems();

                        dialog.popup.setButtons([
                            this.renderBindButton(items)
                        ]);
                    },
                    'Item:onDeselect': (event) => {

                        const dialog = event.getTarget();
                        const items = dialog.getSelectedItems();

                        if (items.length == 0)
                            dialog.popup.setButtons([]);
                        else
                        {
                            dialog.popup.setButtons([
                                this.renderBindButton(items)
                            ]);
                        }
                    },
                    'onDestroy': (event) => {

                        messageBox.close();
                    },
                }
            };

            this.selectorDiolog = new BX.UI.EntitySelector.Dialog(options);
        },

        renderBindButton: function(items) {

            return new BX.UI.Button({
                text: BX.message('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_BIND_POPUP_BIND_BTN') + (items.length > 1 ? ' (' + items.length + ')' : ''),
                className: 'ui-btn-primary ui-btn-round ui-btn-icon-add',
                onclick: (btn, event) => {

                    const ids = items.map(item => item.id);

                    this.bindAction(ids);
                }
            });
        },

        bindAction: function(ids = []) {

            var _this = this;

            console.log('bindAction', ids, this.data, this.bindingBtnNode);

            var data = { ...this.data };
            data.ids = ids;
            data.entityType = this.entityType;
            data.entityId = this.entityId;

            // BX.insertBefore(BX.create('span', { attrs: { className: 'halyk-order-crm-deal-link' }, text: 'test' } ), this.bindingBtnNode);

            BX.ajax({   
                url: this.ajaxPath + '?action=bindDeals&sessid=' + BX.bitrix_sessid(),
                data: data,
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

                    console.log(response);

                    if (response.message)
                    {
                        BX.UI.Notification.Center.notify({
                            content: response.message,
                        });
                    }

                    if (response.success)
                    {
                        if (response.links && response.links.length > 0)
                        {
                            response.links.forEach((link) => {

                                if ($(link).length > 0)
                                    BX.insertBefore($(link)[0], _this.bindingBtnNode);
                            });
                        }

                        if (_this.selectorDiolog)
                            _this.selectorDiolog.destroy();
                    }
                },
                onfailure: function() {

                    
                }
            });
        },
    }
    
    return OrdersTab;
})();