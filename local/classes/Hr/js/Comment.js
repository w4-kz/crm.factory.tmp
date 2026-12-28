BX.namespace("BX");
if (typeof(BX.HfsHrComment) === "undefined") {
    BX.HfsHrComment = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this._htmlCommentId = "";
    };
    BX.HfsHrComment.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config ? config : {};
            this._serviceUrl = this.getSetting('serviceUrl', '');
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsHrComment: could not find service URL.';
            }
            // перехват события: Клик по "Комментарий"
            this._htmlCommentId = this.getSetting('commentId', '');
            let btn = document.getElementById(this._htmlCommentId);
            if(btn)
            {
                BX.bind(
                    btn,
                    "click",
                    BX.delegate(this.handleAddComment, this)
                );
            }
        },
        getSetting: function (name, defaultval) {
            return typeof (this._settings[name]) != 'undefined' ? this._settings[name] : defaultval;
        },
        setSetting: function (name, value) {
            this._settings[name] = value;
        },
        handleAddComment: function(){
            this.saveComment();
        },
        saveComment: function(){
            let id = this._id;
            if(typeof parseInt(id) == 'undefined' || parseInt(id) === 0)
            {
                this.error({'ERROR': BX.message('JS_W4A_SAVE_COMMENT_ID_IS_EMPTY')});
                return;
            }
            let self = this;
            let comment = '';
            let title =  BX.message('JS_W4A_COMMENT_TITLE');
            let commentFieldLabel = BX.message('JS_W4A_COMMENT_FIELD_LABEL');
            let uniqPrefix = 'w4a-set-comment';
            let content = `
                <div style="padding: 5px;" id="`+uniqPrefix+`-container">
                    <div data-name="w4a-edit" class="">
                            <span class="w4a-field-label">`+commentFieldLabel+`</span>
                        <div class="ui-ctl ui-ctl-textarea">
                            <textarea id="`+uniqPrefix+`-item-comment" class="ui-ctl-element">`+comment+`</textarea>
                        </div>
                    </div>
                </div>`;
            BX.UI.Dialogs.MessageBox.show(
                {
                    message: content,
                    title: title,
                    minWidth: 600,
                    maxWidth: 860,
                    buttons: BX.UI.Dialogs.MessageBoxButtons.OK_CANCEL,
                    onOk: function(messageBox)
                    {
                        let comment = BX(uniqPrefix+'-item-comment').value;
                        self.addComment(comment);
                        messageBox.close();
                    },
                }
            );
        },
        rejectComment: function(e){
            let id = this._id;
            if(typeof parseInt(id) == 'undefined' || parseInt(id) === 0)
            {
                this.error({'ERROR': BX.message('JS_W4A_SAVE_COMMENT_ID_IS_EMPTY')});
                return;
            }
            let self = this;
            let comment = '';
            let title =  BX.message('JS_W4A_COMMENT_TITLE');
            let commentFieldLabel = BX.message('JS_W4A_COMMENT_FIELD_LABEL');
            let uniqPrefix = 'w4a-set-comment';
            let content = `
                <div style="padding: 5px;" id="`+uniqPrefix+`-container">
                    <div data-name="w4a-edit" class="">
                            <span class="w4a-field-label">`+commentFieldLabel+`</span>
                        <div class="ui-ctl ui-ctl-textarea">
                            <textarea id="`+uniqPrefix+`-item-comment" class="ui-ctl-element">`+comment+`</textarea>
                        </div>
                    </div>
                </div>`;
            BX.UI.Dialogs.MessageBox.show(
                {
                    message: content,
                    title: title,
                    minWidth: 600,
                    maxWidth: 860,
                    buttons: BX.UI.Dialogs.MessageBoxButtons.OK_CANCEL,
                    onOk: function(messageBox)
                    {
                        // эмулируем click по btn "Сохранить"
                        let obj = $(e).closest('#ui-stageflow-select-final-stage-popup');
                        let btnSuccess = $(obj).find('.ui-btn.ui-btn-success');
                        if(typeof btnSuccess[0] !== 'undefined'){
                            let btn = btnSuccess[0];
                            $(btn).click();
                        }
                        let comment = BX(uniqPrefix+'-item-comment').value;
                        self.addComment("Причина отказа: " + comment);
                        messageBox.close();
                    },
                }
            );
        },
        addComment: function(commentText){
            let postData = {
                'MODE': 'ADD_COMMENT',
                'OWNER_TYPE': this.getSetting('ownerType', ''),
                'VIEW_TYPE': this.getSetting('viewType', ''),
                'PERMISSION_ENTITY_TYPE': this.getSetting('permissionEntityType', ''),
                'sessId': this.getSetting('sessId', ''),
                'entityTypeId': this.getSetting('entityTypeId'),
                'entityId': this._id,
                'commentText': commentText,
                'userId': parseInt(this.getSetting('userId', 0)),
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
                case 'ADD_COMMENT':
                    if(data['RESULT']['ERROR']){
                        this.error(data);
                        return;
                    }
                    if(data['RESULT']['SOURCES']){
                        location.reload();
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
        handleReject: function(e){
            let id = parseInt($(e).data('stage-id'));
            if( id !== 248) // Другая причина
                return;

            this.rejectComment(e);
        },
    };
    BX.HfsHrComment.create = function (id, config){
        let self = new BX.HfsHrComment();
        self.initialize(id, config);
        return self;
    };

}
BX.ready(function(){
    // отказ: выбор причины
    BX.bindDelegate(document.body, 'click', {className: 'crm-list-fail-deal-button'}, function(e) {
        BX.HfsHrCommentOn.handleReject(this);
    });
})