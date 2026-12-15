Ext.Loader.setPath('Tualo.VoteManagerCandidates.lazy', './votemanager-candidates');

Ext.define('Tualo.routes.VoteManagerCandidates', {
    statics: {
        canRead: async function () {
            const response = await fetch('./votemanager-candidates/access');
            if (!response.ok) {
                throw new Error('Kandidaturberechtigung konnte nicht geprüft werden.');
            }
            const data = await response.json();
            if (!data.success || typeof data.canRead !== 'boolean') {
                throw new Error('Kandidaturberechtigung konnte nicht geprüft werden.');
            }
            return data.canRead;
        },
        load: async function () {
            return await Tualo.routes.VoteManagerCandidates.canRead()
                ? [{ name: 'Kandidaturen', path: '#votemanager-candidates' }] : [];
        }
    },
    url: 'votemanager-candidates',
    handler: {
        action: function () {
            Ext.getApplication().addView('Tualo.VoteManagerCandidates.lazy.Editor');
        },
        before: async function (action) {
            try {
                if (await Tualo.routes.VoteManagerCandidates.canRead()) {
                    action.resume();
                    return;
                }
                Ext.Msg.alert('Kandidaturen', 'Keine Berechtigung für Kandidaturen.');
            } catch (error) {
                Ext.Msg.alert('Kandidaturen', Ext.String.htmlEncode(error.message));
            }
            action.stop();
        }
    }
});
