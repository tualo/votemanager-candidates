Ext.define('Tualo.VoteManagerCandidates.lazy.Editor', {
    extend: 'Tualo.VoteManagerApplication.RecordEditor',
    title: 'Kandidaturen',
    routePath: './votemanager-candidates/',
    editorTitle: 'Kandidatur',

    showEditor: function (email, data) {
        const photo = {
            field_type: 'candidate-photo',
            value: data.hasPhoto ? this.routePath + 'photo?' + new URLSearchParams({ email: email }) : null
        };
        this.callParent([email, { ...data, fields: [photo, ...data.fields] }]);
    },

    fieldConfig: function (field, editable) {
        if (field.field_type !== 'candidate-photo') {
            return this.callParent(arguments);
        }
        const photoUrl = field.value;
        return {
            xtype: 'fieldset',
            title: 'Kandidatenfoto',
            items: photoUrl ? [{
                xtype: 'component',
                autoEl: {
                    tag: 'img',
                    src: photoUrl,
                    alt: 'Kandidatenfoto (Vorschau)',
                    style: { display: 'block', maxWidth: '100%', maxHeight: '220px' }
                }
            }, {
                xtype: 'button',
                text: 'Foto herunterladen',
                href: photoUrl + '&download=1',
                hrefTarget: '_blank'
            }] : [{
                xtype: 'component',
                html: 'Kein Kandidatenfoto vorhanden.'
            }]
        };
    },

    actionButtons: function (data, email, submit) {
        const encode = Ext.String.htmlEncode;
        const buttons = [];
        const finalize = data.finalizeDialog;
        const message = data.messageDialog;
        if (finalize) {
            buttons.push({
                text: encode(finalize.confirm),
                handler: () => this.confirmAction(finalize, () => submit('finalize', {}, finalize.title))
            });
        }
        if (message) {
            buttons.push({
                text: encode(message.title),
                handler: () => this.composeMessage(email, message, submit)
            });
        }
        return buttons;
    },

    composeMessage: function (email, texts, submit) {
        const encode = Ext.String.htmlEncode;
        const editor = this.editorWindow;
        const body = Ext.create('Ext.form.field.TextArea', {
            fieldLabel: encode(texts.body),
            labelAlign: 'top',
            allowBlank: false,
            allowOnlyWhitespace: false,
            maxLength: texts.maxLength,
            enforceMaxLength: true,
            height: 210
        });
        const dialog = Ext.create('Ext.window.Window', {
            title: encode(texts.title),
            modal: true,
            width: 560,
            maxWidth: Ext.getBody().getViewSize().width,
            bodyPadding: 12,
            layout: 'anchor',
            defaults: { anchor: '100%' },
            items: [
                { xtype: 'component', html: encode(texts.recipient + ': ' + email) },
                body
            ],
            buttons: [{
                text: encode(texts.cancel),
                handler: () => dialog.close()
            }, {
                text: encode(texts.send),
                handler: async function (button) {
                    if (!body.isValid()) {
                        return;
                    }
                    button.setDisabled(true);
                    dialog.setLoading(encode(texts.sending));
                    try {
                        if (await submit('message', { message: body.getValue() }, texts.sending, false)) {
                            if (!dialog.destroyed) {
                                dialog.close();
                            }
                            Ext.Msg.alert(encode(texts.title), encode(texts.sent));
                        }
                    } finally {
                        if (!dialog.destroyed) {
                            dialog.setLoading(false);
                            button.setDisabled(false);
                        }
                    }
                }
            }]
        });
        dialog.mon(editor, 'destroy', () => dialog.destroy());
        dialog.show();
    }
});
