BX.namespace("BX.OneBIt.HalykMarket.EntityDetails");

BX.OneBIt.HalykMarket.EntityDetails = (function() {

    var EntityDetails = function (parameters) {

        // console.log(parameters);

        this.entityId = parameters.entityId ?? 0;
        this.entityTypeId = parameters.entityTypeId ?? 0;
        this.assetsPath = parameters.assetsPath ?? null;
        this.reloadOrders = false;
        this.fields = parameters.fields ?? [];
        this.currentIin = '';

        this.halykOrderTab = null;

        this.nestedSelectFields = Array.isArray(parameters.nestedSelectFields) ? parameters.nestedSelectFields : [];
        this.nestedSelectEnums = parameters.nestedSelectEnums;
        this.nestedSelectEnumIds = parameters.nestedSelectEnumIds;

        this.init();
    }

    EntityDetails.prototype =
    {
        init: function() {

            this._onEntityEditorInit = BX.delegate(this.onEntityEditorInit, this);
            BX.addCustomEvent('BX.Crm.EntityEditor:onInit', this._onEntityEditorInit);

            this._onEntityReload = BX.delegate(this.onEntityReload, this);
            BX.addCustomEvent('BX.Crm.EntityEditor:onEntityReload', this._onEntityReload);

            this._onTabShow = BX.delegate(this.onTabShow, this);
            BX.addCustomEvent('onEntityDetailsTabShow', $.proxy(this._onTabShow, this));

            this._onEntityEditorFieldLayout = BX.delegate(this.onEntityEditorFieldLayout, this);
            BX.addCustomEvent('BX.UI.EntityEditorField:onLayout', this._onEntityEditorFieldLayout);

            $(document).on('click','body .ui-ctl-icon-clear', function() {
                var inpt = $(this).parent().find('input');
                if (inpt[0]) $(inpt[0]).val('');
            });

            if (this.entityTypeId == 4)
            {
                BX.addCustomEvent('onPopupFirstShow', (a) => {
                    if (a.uniquePopupId.includes('menu-popup-address_type_menu'))
                    {
                        $(a.popupContainer).find('.menu-popup-item').get().forEach(item => {
                            const text = item.querySelector('.menu-popup-item-text')?.textContent.trim();
                            if (text === 'Адрес регистрации' || text === 'Адрес бенефициара') {
                                item.remove();
                            }
                        });
                    }
                });
            }

            var _this = this;

            $(document).on('click','body #search_order_by_number_btn', function() {
                _this.onOrderNumberSearch();
            });

            $(document).on('click','body #reset_order_by_number_btn', function() {
                _this.onOrderNumberSearchReset();
            });

            $(document).on('input','body [name="ORDER_NUMBER"]', function() {
                $(this).parent().removeClass('ui-ctl-warning');
            });
        },

        onEntityEditorInit: function(entity) {

            if (this.entityTypeId == 4)
            {
                const addressField = entity?._scheme?._elements?.[0]?._elements?.[0]?._elements
                  ?.find(field => field?._name === "ADDRESS");

                if (addressField?._settings?.data?.addressZoneConfig) {
                    addressField._settings.data.addressZoneConfig.currentZoneAddressTypes = ["11", "1", "6"];
                }
            }

            if (this.fields.IIN && entity._model && entity._model._data && entity._model._data[this.fields.IIN.FIELD_NAME])
            {
                this.currentIin = entity._model._data[this.fields.IIN.FIELD_NAME].VALUE;
            }
        },

        onTabShow: function(tab) {

            if (tab.getId() == 'halyk_order_tab') {

                this.halykOrderTab = tab;

                if (tab._loader._isRequestRunning || !tab._loader._isLoaded || this.reloadOrders)
                {
                    if (tab._loader._isRequestRunning || !tab._loader._isLoaded || this.reloadOrders)
                        this.placeTabLoader(tab);
                }

                if (this.reloadOrders) {
                    tab._loader._startRequest(tab._loader._params);
                    this.reloadOrders = false;
                }
            }
        },

        onEntityReload: function(params) {

            if (this.fields.IIN && this.fields.IIN.FIELD_NAME && params.entityData && params.entityData[this.fields.IIN.FIELD_NAME])
            {
                if (this.currentIin !== params.entityData[this.fields.IIN.FIELD_NAME].VALUE)
                    this.reloadOrders = true;

                this.currentIin = params.entityData[this.fields.IIN.FIELD_NAME].VALUE;
            }
        },

        onEntityEditorFieldLayout: function(field) {

            if (this.nestedSelectFields.includes(field.getId()))
            {
                if (!field.isInSingleEditMode()) return;

                const container = field._innerWrapper;

                const selectedValue = field.getValue().VALUE;

                // Reverse lookup: Find XML_ID by enum ID
                const xmlIdByEnumId = Object.entries(this.nestedSelectEnumIds[field.getId()]).reduce((acc, [xmlId, id]) => {
                    acc[id] = xmlId;
                    return acc;
                }, {});

                // Step 1: Group children under their parents
                const parents = {};
                const children = {};

                let currentParent = null;
                for (const [xmlId, label] of Object.entries(this.nestedSelectEnums[field.getId()])) {
                    if (xmlId.startsWith("parent_")) {
                        currentParent = xmlId;
                        parents[xmlId] = label;
                        children[xmlId] = [];
                    } else if (currentParent) {
                        children[currentParent].push({
                            xmlId,
                            label,
                            id: this.nestedSelectEnumIds[field.getId()][xmlId]
                        });
                    }
                }

                // Step 2: Guess selected parent by selected enum ID
                const selectedXmlId = xmlIdByEnumId[selectedValue] || null;
                let selectedParentXmlId = null;
                if (selectedXmlId) {
                    for (const [parentXmlId, childList] of Object.entries(children)) {
                        if (childList.some(child => child.xmlId === selectedXmlId)) {
                            selectedParentXmlId = parentXmlId;
                            break;
                        }
                    }
                }

                // if (selectedParentXmlId && !field.isInSingleEditMode())
                // {
                //     console.log(field);
                //     console.log(selectedParentXmlId);
                //     console.log(this.nestedSelectEnums[field.getId()][selectedParentXmlId]);

                //     return;
                // }

                const parentSelectContainer = BX.create("span", {
                    attrs: { className: 'enumeration-select field-item' }
                });

                // Step 3: Build selects
                const parentSelect = BX.create("select", {
                    attrs: { className: "crm-parent-select" },
                    events: {
                        change: function () {
                            renderChildSelect(this.value);
                        }
                    }
                });

                parentSelectContainer.appendChild(parentSelect);

                for (const [xmlId, label] of Object.entries(parents)) {
                    parentSelect.appendChild(BX.create("option", {
                        attrs: {
                            value: xmlId,
                            selected: xmlId === selectedParentXmlId
                        },
                        text: label
                    }));
                }

                const childSelectContainer = BX.create("span", {
                    attrs: { className: 'enumeration-select field-item' }
                });

                var enums = this.nestedSelectEnums;

                function renderChildSelect(parentXmlId) {
                    BX.clean(childSelectContainer);

                    const childSelect = BX.create("select", {
                        attrs: { className: "crm-child-select", name: field.getId() },
                        events: {
                            // change: function () {
                            //     const selectedChildId = parseInt(this.value);
                            //     field.setValue(selectedChildId); // Set enum ID back to field
                            // }
                        }
                    });

                    for (const child of children[parentXmlId] || []) {

                        if (child.label.includes(enums[field.getId()][parentXmlId] + ' - '))
                            child.label = child.label.replace(enums[field.getId()][parentXmlId] + ' - ', '');

                        childSelect.appendChild(BX.create("option", {
                            attrs: {
                                value: child.id,
                                selected: child.id === selectedValue
                            },
                            text: child.label
                        }));
                    }

                    childSelectContainer.appendChild(childSelect);
                }

                renderChildSelect(selectedParentXmlId || Object.keys(parents)[0]);

                BX.clean(container);
                container.appendChild(parentSelectContainer);
                container.appendChild(childSelectContainer);
            }
        },

        onOrderNumberSearch: function() {
            
            if (!this.halykOrderTab) return;

            var orderNumber = '';
            var inpt = $(this.halykOrderTab._container).find('[name="ORDER_NUMBER"]');
            if (inpt.length > 0)
            {
                orderNumber = $(inpt[0]).val();
                $(inpt[0]).parent().removeClass('ui-ctl-warning');
            }

            if (!orderNumber) 
            {
                BX.UI.Notification.Center.notify({
                    content: "Номер заказа не указан"
                });

                if (inpt[0])
                {
                    $(inpt[0]).parent().addClass('ui-ctl-warning');
                }

                return;
            }

            var params = this.halykOrderTab._loader._params;
            params.ORDER_NUMBER = orderNumber;

            this.halykOrderTab._loader._startRequest(params);

            this.placeTabLoader(this.halykOrderTab);
        },

        onOrderNumberSearchReset: function() {

            if (!this.halykOrderTab) return;

            var params = this.halykOrderTab._loader._params;

            if (!params.ORDER_NUMBER) return;

            var inpt = $(this.halykOrderTab._container).find('[name="ORDER_NUMBER"]');
            if (inpt.length > 0)
            {
                $(inpt[0]).val('');
            }

            delete params.ORDER_NUMBER;

            this.halykOrderTab._loader._startRequest(params);

            this.placeTabLoader(this.halykOrderTab);
        },

        placeTabLoader: function(tab) {

            if (tab instanceof BX.Crm.EntityDetailTab)
            {
                $(tab._container).html(this.assetsPath ? '<div style="width: 100%; height: 100%; text-align: center;"><img style="width: 100px;" src="'+this.assetsPath+'/images/round_spinner.svg"></div>' : '<h3>loading...</h3>');
            }
        },
    }
    
    return EntityDetails;
})();