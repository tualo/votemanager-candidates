Ext.define('Tualo.VoteManagerCandidates.lazy.Editor', {
    extend: 'Tualo.VoteManagerApplication.RecordEditor',
    title: 'Kandidaturen',
    routePath: './votemanager-candidates/',
    editorTitle: 'Kandidatur',

    showEditor: function (email, data) {
        this.callParent([email, { ...data, fields: [this.photoField(email, data), ...data.fields] }]);
    },

    photoField: function (email, data) {
        return {
            field_type: 'candidate-photo',
            value: data.hasPhoto ? this.photoUrl(email, data) : null,
            crop: data.photoCrop,
            tools: this.photoEditTools(email, data)
        };
    },

    photoUrl: function (email, data) {
        const params = new URLSearchParams({ email });
        if (data.photoVersion) {
            params.set('v', data.photoVersion);
        }
        return this.routePath + 'photo?' + params;
    },

    fieldConfig: function (field, editable) {
        if (field.field_type !== 'candidate-photo') {
            return this.callParent(arguments);
        }
        const photoUrl = field.value;
        const tools = [...field.tools];
        if (photoUrl && field.crop) {
            return this.croppedPhotoConfig(photoUrl, field.crop, tools);
        }
        if (photoUrl) {
            tools.push(this.photoTool('download', 'Foto herunterladen', () => {
                const link = document.createElement('a');
                link.href = photoUrl + '&download=1';
                link.download = '';
                link.click();
            }));
        }
        return this.photoFieldset(tools, photoUrl ? {
            xtype: 'component',
            autoEl: {
                tag: 'img',
                src: photoUrl,
                alt: 'Kandidatenfoto (Vorschau)',
                style: { display: 'block', maxWidth: '100%', maxHeight: '220px' }
            }
        } : {
            xtype: 'component',
            html: 'Kein Kandidatenfoto vorhanden.'
        });
    },

    photoTool: function (glyph, tooltip, handler) {
        return {
            xtype: 'glyphtool',
            glyph,
            tooltip,
            handler,
            darkColor: true,
            newLineText: false,
            autoEl: { tag: 'button', type: 'button' },
            style: { background: 'transparent', border: 0, padding: '4px' }
        };
    },

    photoEditTools: function (email, data) {
        if (!data.photoVersion) {
            return [];
        }
        const tools = [this.photoTool('upload', data.hasPhoto ? 'Foto ersetzen' : 'Foto hochladen',
            () => this.openPhotoUpload(email, data))];
        if (data.hasPhoto) {
            tools.push(this.photoTool('crop', 'Bildausschnitt bearbeiten', () => this.openPhotoCrop(email, data)));
        }
        return tools;
    },

    photoFieldset: function (tools, preview) {
        return {
            xtype: 'fieldset',
            itemId: 'candidatePhotoFieldset',
            title: 'Kandidatenfoto',
            items: [
                ...(tools.length ? [{
                    xtype: 'container',
                    layout: { type: 'hbox', pack: 'end' },
                    items: tools
                }] : []),
                preview
            ]
        };
    },

    croppedPhotoConfig: function (photoUrl, crop, tools) {
        const view = this;
        let image;
        let objectUrl;
        const download = this.photoTool('download', 'Foto herunterladen', (event, target, owner, tool) => {
            if (!image) {
                return;
            }
            let canvas;
            try {
                canvas = view.cropPhoto(image, crop);
            } catch (error) {
                view.showError(error);
                return;
            }
            tool.setDisabled(true);
            canvas.toBlob(blob => {
                if (tool.destroyed || tool.destroying) {
                    return;
                }
                tool.setDisabled(false);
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
        });
        download.itemId = 'cropDownload';
        download.disabled = true;
        return {
            ...this.photoFieldset([...tools, download], {
                xtype: 'component',
                itemId: 'cropPreview',
                html: 'Bildausschnitt wird geladen …'
            }),
            listeners: {
                afterrender: async function (fieldset) {
                    const preview = fieldset.down('#cropPreview');
                    try {
                        const photo = new Image();
                        photo.alt = 'Gewählter Ausschnitt des Kandidatenfotos';
                        photo.src = photoUrl;
                        await photo.decode();
                        if (fieldset.destroyed || fieldset.destroying) {
                            return;
                        }
                        const box = document.createElement('div');
                        const ratio = photo.naturalWidth / photo.naturalHeight;
                        Object.assign(box.style, {
                            position: 'relative',
                            overflow: 'hidden',
                            width: Math.min(photo.naturalWidth * crop.w, 220 * crop.w * ratio / crop.h) + 'px',
                            maxWidth: '100%'
                        });
                        window.VoteManagerPhotoBox.apply(box, photo, { ...crop, ratio });
                        box.appendChild(photo);
                        preview.getEl().dom.replaceChildren(box);
                        image = photo;
                        fieldset.updateLayout();
                        fieldset.down('#cropDownload').setDisabled(false);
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

    cropPhoto: function (image, crop) {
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

    savePhoto: async function (dialog, email, data, values) {
        const editor = this.editorWindow;
        const payload = new FormData();
        Object.entries({ email, version: data.photoVersion, ...values }).forEach(([key, value]) => payload.append(key, value));
        dialog.setLoading('Fotoänderung wird gespeichert …');
        try {
            await this.request('photo', { method: 'POST', body: payload });
            if (!dialog.destroyed) {
                dialog.close();
            }
            if (!editor.destroyed && !editor.destroying) {
                try {
                    await this.refreshPhoto(editor, email);
                } catch (error) {
                    if (!editor.destroyed && !editor.destroying) {
                        this.showError(new Error('Die Fotoänderung wurde gespeichert, aber die Anzeige konnte nicht aktualisiert werden: ' + error.message));
                    }
                }
            }
        } catch (error) {
            if (!dialog.destroyed) {
                this.showError(error);
            }
        } finally {
            if (!dialog.destroyed) {
                dialog.setLoading(false);
            }
        }
    },

    refreshPhoto: async function (editor, email) {
        const form = editor.down('form');
        const previous = form.down('#candidatePhotoFieldset');
        previous.setLoading('Kandidatenfoto wird aktualisiert …');
        try {
            const data = await this.request('record?' + new URLSearchParams({ email }), { cache: 'no-store' });
            if (!editor.destroyed && !editor.destroying) {
                const index = form.items.indexOf(previous);
                const next = this.fieldConfig(this.photoField(email, data), false);
                form.remove(previous, true);
                form.insert(index, next);
            }
        } finally {
            if (!previous.destroyed && !previous.destroying) {
                previous.setLoading(false);
            }
        }
    },

    openPhotoUpload: function (email, data) {
        const fileInput = Ext.create('Ext.form.field.File', {
            fieldLabel: 'Bilddatei',
            labelAlign: 'top',
            buttonText: 'Datei auswählen',
            listeners: {
                afterrender: field => field.fileInputEl.dom.accept = 'image/jpeg,image/png,image/webp'
            }
        });
        const dialog = Ext.create('Ext.window.Window', {
            title: data.hasPhoto ? 'Kandidatenfoto ersetzen' : 'Kandidatenfoto hochladen',
            modal: true,
            width: 460,
            bodyPadding: 12,
            layout: 'anchor',
            defaults: { anchor: '100%' },
            items: [fileInput, {
                xtype: 'component',
                html: 'JPEG, PNG oder WebP, max. 5 MiB. Nach dem Upload kann der Ausschnitt gewählt werden.'
            }],
            buttons: [{
                text: 'Abbrechen',
                handler: () => dialog.close()
            }, {
                text: 'Hochladen',
                handler: () => {
                    const file = fileInput.fileInputEl.dom.files[0];
                    if (!file || file.size > data.photoUploadLimit) {
                        this.showError(new Error('Wählen Sie eine Bilddatei mit höchstens 5 MiB.'));
                        return;
                    }
                    const save = () => this.savePhoto(dialog, email, data, {
                        action: 'upload', photo: file, replace: data.hasPhoto ? '1' : '0'
                    });
                    if (data.hasPhoto) {
                        this.confirmAction({
                            title: 'Kandidatenfoto ersetzen',
                            message: 'Das bisherige Foto und sein Ausschnitt werden ersetzt. Möchten Sie fortfahren?',
                            confirm: 'Ersetzen',
                            cancel: 'Abbrechen'
                        }, save);
                    } else {
                        save();
                    }
                }
            }]
        });
        dialog.mon(this.editorWindow, 'destroy', () => dialog.destroy());
        dialog.show();
    },

    openPhotoCrop: async function (email, data) {
        if (!window.VoteManagerPhotoCrop) {
            this.showError(new Error('Der Bildausschnitt-Editor konnte nicht geladen werden.'));
            return;
        }
        const editor = this.editorWindow;
        const image = new Image();
        image.alt = 'Kandidatenfoto';
        image.draggable = false;
        image.src = this.photoUrl(email, data);
        editor.setLoading('Kandidatenfoto wird geladen …');
        try {
            await image.decode();
        } catch (error) {
            if (!editor.destroyed) {
                this.showError(error);
            }
            return;
        } finally {
            if (!editor.destroyed) {
                editor.setLoading(false);
            }
        }
        if (editor.destroyed) {
            return;
        }

        let crop;
        let unmount;
        const dialog = Ext.create('Ext.window.Window', {
            title: 'Bildausschnitt bearbeiten',
            modal: true,
            width: 520,
            maxWidth: Ext.Element.getViewportWidth(),
            scrollable: true,
            bodyPadding: 12,
            layout: 'anchor',
            defaults: { anchor: '100%' },
            items: [{
                xtype: 'component',
                html: 'Rahmen verschieben oder an den Ecken ziehen. Mit den Pfeiltasten verschieben, mit Umschalt + Pfeil hoch/runter verkleinern oder vergrößern.'
            }, {
                xtype: 'component',
                autoEl: {
                    tag: 'div',
                    children: [{
                        tag: 'div',
                        cls: 'vm-candidate-crop',
                        children: [{
                            tag: 'div',
                            cls: 'vm-candidate-crop__rect',
                            tabindex: 0,
                            role: 'group',
                            'aria-label': 'Auswahlrahmen für den Bildausschnitt',
                            children: ['nw', 'ne', 'sw', 'se'].map(handle => ({
                                tag: 'span', cls: 'vm-candidate-crop__handle', 'data-handle': handle
                            }))
                        }]
                    }]
                },
                listeners: {
                    afterrender: component => {
                        const box = component.getEl().dom.firstElementChild;
                        const rect = box.firstElementChild;
                        box.style.width = Math.min(image.naturalWidth, 480, 420 * image.naturalWidth / image.naturalHeight) + 'px';
                        box.prepend(image);
                        unmount = window.VoteManagerPhotoCrop.mount(box, image, rect, data.photoCrop, selection => { crop = selection; });
                    },
                    destroy: () => { if (unmount) unmount(); }
                }
            }],
            buttons: [{
                text: 'Abbrechen',
                handler: () => dialog.close()
            }, {
                text: 'Bildausschnitt speichern',
                handler: () => {
                    if (crop) {
                        this.savePhoto(dialog, email, data, {
                            action: 'crop', foto_x: crop.x, foto_y: crop.y,
                            foto_w: crop.w, foto_h: crop.h, foto_ratio: crop.ratio
                        });
                    } else {
                        this.showError(new Error('Der Bildausschnitt ist noch nicht verfügbar.'));
                    }
                }
            }]
        });
        dialog.mon(editor, 'destroy', () => dialog.destroy());
        dialog.show();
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
