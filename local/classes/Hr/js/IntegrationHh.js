BX.namespace("BX");
if (typeof(BX.HfsHrIntegrationHh) === "undefined") {
    BX.HfsHrIntegrationHh = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
    };
    BX.HfsHrIntegrationHh.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsHrIntegrationHh: could not find service URL.';
            }
            // перехват события: Клик по кнопке
            let btn = document.getElementById('hfs-open-hh');
            if(btn)
            {
                BX.bind(
                    btn,
                    "click",
                    BX.delegate(this.handleHeadHunterSearch, this)
                );
            }
            let btnd = document.getElementById('hfs-open-hh-detail');
            if(btnd)
            {
                BX.bind(
                    btnd,
                    "click",
                    BX.delegate(this.handleHeadHunterDetail, this)
                );
            }
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },

        handleHeadHunterSearch: function(){
            BX.SidePanel.Instance.open('/local/page/hh/hh_search.php', {
                requestMethod: "post",
                width: 1200,
                cacheable: false,
                allowChangeHistory: false,
                requestParams:{
                    cardId: this._id,
                },
            });
        },
        handleHeadHunterDetail: function(){
            BX.SidePanel.Instance.open('/local/page/hh/hh_detail_candidate.php', {
                requestMethod: "post",
                width: 1200,
                cacheable: false,
                allowChangeHistory: false,
                requestParams:{
                    cardId: this._id,
                },
            });
        },
    };
    BX.HfsHrIntegrationHh.create = function (id, config){
        let self = new BX.HfsHrIntegrationHh();
        self.initialize(id, config);
        return self;
    };
}