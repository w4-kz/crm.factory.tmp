BX.namespace("BX");
if (typeof BX.HfsCustomizationTicketComment === "undefined") {
    BX.HfsCustomizationTicketComment = function () {
        this._id = 0;
        this._settings = {};
        this._serviceUrl = "";
        this._htmlCommentId = "";
    };
    BX.HfsCustomizationTicketComment.prototype = {
        initialize: function (id, config) {
            this._id = id;
            this._settings = config || {};

            this._serviceUrl = this.getSetting('serviceUrl', '');
            if (!BX.type.isNotEmptyString(this._serviceUrl)) {
                throw 'BX.HfsCustomizationTicketComment: could not find service URL.';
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
        handleAddComment: function(e){
            if (e) {
                e.preventDefault();
                e.stopPropagation();
            }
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
            let title =  BX.message('JS_W4A_COMMENT_TITLE');
            let commentFieldLabel = BX.message('JS_W4A_COMMENT_FIELD_LABEL');
            let uniqPrefix = 'w4a-set-comment';

            let htmlTextArea = '<textarea id="' + uniqPrefix + '-item-comment" class="ui-ctl-element" required></textarea>';
            let errorNode = BX.create('div', {
                attrs: {
                    id: uniqPrefix + '-comment-error',
                    style: 'display:none;margin-top:6px;color:#d14343;font-size:12px;'
                },
                text: 'Комментарий обязателен'
            });

            let cont = BX.create('div', {
                attrs: {
                    className: '',
                    id: uniqPrefix + '-container',
                    style: 'padding: 5px;',
                },
                children: [
                    BX.create({
                        tag:'div',
                        props: {
                            className: "w4a-edit"
                        },
                        children: [
                            BX.create({
                                tag: 'span',
                                props: {
                                    className: "w4a-field-label"
                                },

                                text: commentFieldLabel,
                            }),
                            BX.create({
                                tag: 'div',
                                props: {
                                    className: "ui-ctl ui-ctl-textarea"
                                },

                                html: htmlTextArea,
                            }),
                            errorNode,
                            BX.create({
                                tag: 'div',
                                props: {
                                    className: ""
                                },
                                attrs:{
                                    style: 'margin:10px;'
                                },
                                children: [
                                    BX.create({
                                        tag: 'div',
                                        attrs:{
                                            id: uniqPrefix + '-file-input'
                                        },
                                    })
                                ]
                            })
                        ]
                    }),

                ]
            });

            BX.UI.Dialogs.MessageBox.show({
                message: cont,
                title: title,
                minWidth: 600,
                maxWidth: 860,
                buttons: BX.UI.Dialogs.MessageBoxButtons.OK_CANCEL,
                onOk: function(messageBox)
                {
                    const ta = BX(uniqPrefix + '-item-comment');
                    const err = BX(uniqPrefix + '-comment-error');

                    const commentText = (ta && ta.value ? ta.value : '').trim();

                    if (!commentText) {
                        if (err) err.style.display = 'block';
                        return false;
                    }

                    if (err) err.style.display = 'none';

                    const fileIds = self.collectFileIds(uniqPrefix);
                    self.addComment(commentText, fileIds);

                    messageBox.close();
                },
            });

            setTimeout(function () {
                self.addMainFileInput(uniqPrefix);
            }, 50);
        },

        collectFileIds: function(uniqPrefix) {
            let wrap = BX(uniqPrefix + '-file-input');
            if (!wrap) return [];

            let ids = [];

            let inputs = wrap.querySelectorAll('input[type="hidden"]');
            inputs.forEach(function(inp){
                let v = parseInt(inp.value, 10);
                if (v > 0) ids.push(v);
            });

            ids = Array.from(new Set(ids));
            return ids;
        },

        addMainFileInput: function (uniqPrefix) {
            let node = BX(uniqPrefix + '-file-input');
            if (!node) return;
            let obj = this.getSetting('fileInputHtml', '');
            if (!obj) return;

            $(node).html(obj);
        },
        addComment: function(commentText, fileIds){
            // console.log('fileIds:');
            // console.log(fileIds);
            let postData = {
                'MODE': 'ADD_COMMENT',
                'sessId': this.getSetting('sessId', ''),
                'entityTypeId': this.getSetting('entityTypeId'),
                'entityId': this._id,
                'commentText': commentText,
                'userId': parseInt(this.getSetting('userId', 0)),
                'fileIds': fileIds || [],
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
                    // console.log('ADD_COMMENT: data');
                    // console.log(data);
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

    };
    BX.HfsCustomizationTicketComment.create = function (id, config) {
        var self = new BX.HfsCustomizationTicketComment();
        self.initialize(id, config);
        return self;
    };
}
