BX.namespace("BX");
if (typeof(BX.HfsCustomizationTicketSLA) === "undefined") {
    BX.HfsCustomizationTicketSLA = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this.isDev = false;
    };
    BX.HfsCustomizationTicketSLA.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            this.isDev = this.getSetting('isDev', false);
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsCustomizationTicketSLA: could not find service URL.';
            }
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },
    };
    BX.HfsCustomizationTicketSLA.create = function (id, config){
        let self = new BX.HfsCustomizationTicketSLA();
        self.initialize(id, config);
        return self;
    };
}


