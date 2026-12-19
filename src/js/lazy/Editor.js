Ext.define('Tualo.VoteManagerCandidates.lazy.Editor', {
    extend: 'Tualo.VoteManagerApplication.RecordEditor',
    title: 'Kandidaturen',
    routePath: './votemanager-candidates/',
    editorTitle: 'Kandidatur',

    showEditor: function (email, data) {
        const photo = {
            field_type: 'candidate-photo',
            value: data.hasPhoto ? this.routePath + 'photo?' + new URLSearchParams({ email: email }) : null,
            crop: data.photoCrop
        };
        this.callParent([email, { ...data, fields: [photo, ...data.fields] }]);
    },

    fieldConfig: function (field, editable) {
        if (field.field_type !== 'candidate-photo') {
            return this.callParent(arguments);
        }
        const photoUrl = field.value;
        if (photoUrl && field.crop) {
            return this.croppedPhotoConfig(photoUrl, field.crop);
        }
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

    croppedPhotoConfig: function (photoUrl, crop) {
        const view = this;
        let canvas;
        let objectUrl;
        return {
            xtype: 'fieldset',
            title: 'Kandidatenfoto',
            items: [{
                xtype: 'component',
                itemId: 'cropPreview',
                html: 'Bildausschnitt wird geladen …'
            }, {
                xtype: 'button',
                itemId: 'cropDownload',
                text: 'Foto herunterladen',
                disabled: true,
                handler: function (button) {
                    button.disable();
                    canvas.toBlob(blob => {
                        if (button.destroyed || button.destroying) {
                            return;
                        }
                        button.enable();
                        if (!blob) {
                            view.showError(new Error('Der Bildausschnitt kann nicht als PNG gespeichert werden.'));
                            return;
                        }
                        if (objectUrl) {
                            URL.revokeObjectURL(objectUrl);
                        }
                        objectUrl = URL.createObjectURL(blob);
                        const link = document.createElement('a');
                        link.href = objectUrl;
                        link.download = 'Kandidatenfoto-Ausschnitt.png';
                        link.click();
                    }, 'image/png');
                }
            }],
            listeners: {
                afterrender: async function (fieldset) {
                    const preview = fieldset.down('#cropPreview');
                    try {
                        canvas = await view.cropPhoto(photoUrl, crop);
                        if (fieldset.destroyed || fieldset.destroying) {
                            return;
                        }
                        canvas.setAttribute('role', 'img');
                        canvas.setAttribute('aria-label', 'Gewählter Ausschnitt des Kandidatenfotos');
                        Object.assign(canvas.style, {
                            display: 'block',
                            width: Math.min(canvas.width, canvas.width * 220 / canvas.height) + 'px',
                            maxWidth: '100%',
                            height: 'auto'
                        });
                        preview.getEl().dom.replaceChildren(canvas);
                        fieldset.updateLayout();
                        fieldset.down('#cropDownload').enable();
                    } catch (error) {
                        if (!fieldset.destroyed) {
                            preview.update('Der Bildausschnitt konnte nicht geladen werden.');
                            view.showError(error);
                        }
                    }
                },
                destroy: function () {
                    if (objectUrl) {
                        URL.revokeObjectURL(objectUrl);
                    }
                }
            }
        };
    },

    cropPhoto: async function (photoUrl, crop) {
        const image = new Image();
        image.src = photoUrl;
        await image.decode();

        const width = image.naturalWidth;
        const height = image.naturalHeight;
        const x = Math.round(crop.x * width);
        const y = Math.round(crop.y * height);
        const cropWidth = Math.min(width, Math.round((crop.x + crop.w) * width)) - x;
        const cropHeight = Math.min(height, Math.round((crop.y + crop.h) * height)) - y;
        if (cropWidth <= 0 || cropHeight <= 0) {
            throw new Error('Der gespeicherte Bildausschnitt liegt außerhalb des Fotos.');
        }

        const canvas = document.createElement('canvas');
        canvas.width = cropWidth;
        canvas.height = cropHeight;
        const context = canvas.getContext('2d');
        if (!context) {
            throw new Error('Der Bildausschnitt kann im Browser nicht erstellt werden.');
        }
        context.drawImage(image, x, y, cropWidth, cropHeight, 0, 0, cropWidth, cropHeight);
        return canvas;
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
