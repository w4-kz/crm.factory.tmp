BX.namespace("BX");
if (typeof(BX.HfsCustomizationTickets) === "undefined") {
    BX.HfsCustomizationTickets = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this.isAdmin = false;
        this.isHfsCrmStages = false;
    };
    BX.HfsCustomizationTickets.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            this.isAdmin = this.getSetting('isAdmin', false);
            this.isHfsCrmStages = this.getSetting('isHfsCrmStages', false);
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsCustomizationTickets: could not find service URL.';
            }
            this.hideStage();
            this.addUserTitleDivs();
            // console.log('this');
            // console.log(this);
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },
        hideStage: function () {
            if (this.isHfsCrmStages) {
                (function hideKanbanColumns(targetIds = [
                    'DT1050_13:UC_9LCQH0', // Передать тикет КЦ
                    'DT1050_14:UC_VD8HPR', // Передать тикет b2b
                    'DT1050_15:UC_S83GYX', // Передать тикет logistic
                    'DT1050_16:UC_R4H0KD', // Передать тикет Бухгалтерия
                    'DT1050_17:UC_APKZA9', // Передать тикет Юристы
                    'DT1050_18:UC_UD4SG5', // Передать тикет Маркетинг
                    'DT1050_13:CLIENT',  //on hold тикет КЦ
                    'DT1050_14:CLIENT',  //on hold тикет b2b
                    'DT1050_15:CLIENT',  //on hold тикет logistic
                    'DT1050_16:CLIENT',  //on hold тикет Бухгалтерия
                    'DT1050_17:CLIENT',  //on hold тикет Юристы
                    'DT1050_18:CLIENT',  //on hold тикет Маркетинг
                ]) {
                    const hideFromRoot = (root) => {
                        targetIds.forEach(id => {
                            const el = (root || document).querySelector(`[data-id="${id}"]`);
                            if (!el) return;
                            (el.closest('.main-kanban-column') || el)
                                .style.setProperty('display', 'none', 'important');
                        });
                    };

                    // 1) Скрыть сразу
                    hideFromRoot(document);

                    // 2) Следить за обновлениями DOM
                    const observeDoc = (doc) => {
                        const mo = new MutationObserver((mutations) => {
                            for (const m of mutations) {
                                if (m.type === 'childList') {
                                    m.addedNodes.forEach((n) => {
                                        if (n.nodeType === 1) hideFromRoot(n);
                                    });
                                } else if (
                                    m.type === 'attributes' &&
                                    m.target?.hasAttribute?.('data-id') &&
                                    targetIds.includes(m.target.getAttribute('data-id'))
                                ) {
                                    hideFromRoot(m.target);
                                }
                            }
                        });
                        mo.observe(doc.documentElement, {
                            childList: true,
                            subtree: true,
                            attributes: true,
                            attributeFilter: ['data-id', 'class'],
                        });
                    };

                    observeDoc(document);

                    // 3) Поддержка iframe (если канбан внутри)
                    const hookFrame = (frame) => {
                        try {
                            const cd = frame.contentDocument;
                            if (!cd) return;
                            hideFromRoot(cd);
                            observeDoc(cd);
                        } catch (e) {}
                    };

                    document.querySelectorAll('iframe').forEach((f) => {
                        if (f.contentDocument?.readyState === 'complete') {
                            hookFrame(f);
                        } else {
                            f.addEventListener('load', () => hookFrame(f), { once: true });
                        }
                    });

                    // 4) Если iframes добавятся позже
                    new MutationObserver((ms) => {
                        ms.forEach((m) =>
                            m.addedNodes.forEach((n) => {
                                if (n.nodeType === 1 && n.tagName === 'IFRAME') {
                                    n.addEventListener('load', () => hookFrame(n), { once: true });
                                    if (n.contentDocument?.readyState === 'complete') hookFrame(n);
                                }
                            })
                        );
                    }).observe(document.documentElement, { childList: true, subtree: true });
                })();
            }
        },
        addUserTitleDivs: function () {
            const PARENT_SEL = '.crm-timeline__card-top_components-container';

            const apply = (root) => {
                const icons = (root || document).querySelectorAll(
                    'a.ui-icon.ui-icon-common-user.crm-timeline__user-icon'
                );

                icons.forEach((icon) => {
                    // 1) проверка родительского контейнера
                    const parentContainer = icon.closest(PARENT_SEL);
                    if (!parentContainer) return;

                    // чтобы не дублировать
                    if (icon.dataset.hfsUserTitleAdded === '1') return;

                    const title = icon.getAttribute('title');
                    if (!title) return;

                    const titleDiv = document.createElement('div');
                    titleDiv.className = 'hfs-comment-user-title';
                    titleDiv.textContent = title;

                    // ВСТАВЛЯЕМ ПЕРЕД <a>
                    if (icon.parentNode) {
                        icon.parentNode.insertBefore(titleDiv, icon);
                    }

                    icon.dataset.hfsUserTitleAdded = '1';
                });
            };

            // сразу прогоняем по существующему DOM
            apply(document);

            // следим за динамической догрузкой (AJAX)
            const observer = new MutationObserver((mutations) => {
                mutations.forEach((m) => {
                    if (m.type === 'childList') {
                        m.addedNodes.forEach((node) => {
                            if (node.nodeType === 1) {
                                apply(node);
                            }
                        });
                    }
                });
            });

            observer.observe(document.body, {
                childList: true,
                subtree: true,
            });
        },


    };
    BX.HfsCustomizationTickets.create = function (id, config){
        let self = new BX.HfsCustomizationTickets();
        self.initialize(id, config);
        return self;
    };
}