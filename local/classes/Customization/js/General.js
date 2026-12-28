BX.namespace("BX");
if (typeof(BX.HfsCustomizationGeneral) === "undefined") {
    BX.HfsCustomizationGeneral = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this.isHfsPn = false;
        this.isAdmin = false;
    };
    BX.HfsCustomizationGeneral.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            this.isHfsPn = this.getSetting('isHfsPn', false);
            this.isAdmin = this.getSetting('isAdmin', false);
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsCustomizationGeneral: could not find service URL.';
            }
            this.hideMicroblogIfHR();
            // console.log('this');
            // console.log(this);
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },
        hideMicroblogIfHR: function () {
            if (this.isHfsPn) {
                var microblogContainer = BX('sonet_log_microblog_container');
                if (microblogContainer) {
                    BX.show(microblogContainer);
                }
                var informer = BX.findChild(document, {className: 'feed-new-message-informer-place'}, true);
                if (informer) {
                    BX.show(informer);
                }
            }
            if (this.isAdmin) {
                var setting = BX.findChild(document, {className: 'menu-settings'}, true);
                if (setting) {
                    BX.show(setting);
                }
                var menuExpand = BX.findChild(document, {className: 'menu-expand'}, true);
                if (menuExpand) {
                    BX.show(menuExpand);
                }
            }
        },
    };
    BX.HfsCustomizationGeneral.create = function (id, config){
        let self = new BX.HfsCustomizationGeneral();
        self.initialize(id, config);
        return self;
    };
}