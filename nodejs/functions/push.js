// Browser notifications (OneSignal) for chat messages, sent only to people who do not have Bitchat on screen.
// The message text is left out on purpose: it would show on locked screens and pass through OneSignal.
const { Op } = require("sequelize");

const QUIET_MS = 15000;        // one alert per chat in this time; a burst of messages is one notification
const lastSent = new Map();
let settings = null, settingsAt = 0;

async function pushSettings(ctx) {
    if (!settings || Date.now() - settingsAt > 60000) {
        const rows = await ctx.wo_config.findAll({ where: { name: ['push', 'web_push', 'web_push_id', 'web_push_key'] }, raw: true });
        settings = Object.fromEntries(rows.map(r => [r.name, r.value]));
        settingsAt = Date.now();
    }
    return settings;
}

// On screen: a connected page that has not told us it went to the background
const isWatching = (ctx, user_id) => (ctx.userIdSocket[user_id] || []).some(s => s.connected && !s.bcHidden);

async function isBlocked(ctx, a, b) {
    return !!(await ctx.wo_blocks.findOne({
        where: { [Op.or]: [{ blocker: a, blocked: b }, { blocker: b, blocked: a }] }, raw: true
    }));
}
module.exports.isBlocked = isBlocked;

function tooSoon(key) {
    const now = Date.now();
    if (now - (lastSent.get(key) || 0) < QUIET_MS) { return true; }
    if (lastSent.size > 5000) {
        for (const [k, t] of lastSent) { if (now - t > QUIET_MS) { lastSent.delete(k); } }
    }
    lastSent.set(key, now);
    return false;
}

// kind: 'user' | 'group' | 'page'. Never throws and is never waited for: a push problem must not hold up a chat.
module.exports.chatPush = async (ctx, kind, data, sender, page_to_id) => {
    try {
        const me = sender && +sender.user_id;
        if (!me) { return; }
        const conf = await pushSettings(ctx);
        if (conf.push != 1 || conf.web_push != 1 || !conf.web_push_id || !conf.web_push_key) { return; }

        const site = ctx.globalconfig.site_url.replace(/\/$/, '');
        const name = [sender.first_name, sender.last_name].filter(Boolean).join(' ') || sender.username;
        let people = [], title = name, text = 'Sent you a message', url, chat_id = me;
        if (kind === 'group') {
            const group = await ctx.wo_groupchat.findOne({ where: { group_id: +data.group_id }, raw: true });
            const members = await ctx.wo_groupchatusers.findAll({ attributes: ['user_id'], where: { group_id: +data.group_id, active: '1' }, raw: true });
            if (!group) { return; }
            people = members.map(m => +m.user_id);
            title = group.group_name;
            text = name + ' sent a message';
            url = site + '/messages';
            chat_id = +data.group_id;
        } else if (kind === 'page') {
            const page = await ctx.wo_pages.findOne({ where: { page_id: +data.page_id }, raw: true });
            if (!page) { return; }
            people = [+page_to_id];
            const fromPage = +page.user_id === me;
            if (fromPage) { title = page.page_title || page.page_name; }
            else { text = 'Sent a message to ' + (page.page_title || page.page_name); }
            url = site + '/messages?page=' + page.page_id + '&user=' + (fromPage ? +page_to_id : me);
            chat_id = +page.page_id;
        } else {
            people = [+data.to_id];
            url = site + '/messages/' + me;
        }
        people = [...new Set(people)].filter(id => id > 0 && id !== me && !isWatching(ctx, id));
        if (!people.length) { return; }

        const muted = await ctx.wo_mute.findAll({ attributes: ['user_id'], where: { user_id: people, type: kind, chat_id: chat_id, notify: 'no' }, raw: true });
        const quiet = new Set(muted.map(m => +m.user_id));
        const topic = 'chat-' + kind + '-' + chat_id + (kind === 'page' ? '-' + me : '');
        const users = await ctx.wo_users.findAll({ attributes: ['user_id', 'web_device_id'], where: { user_id: people, web_device_id: { [Op.ne]: '' } }, raw: true });
        const ids = [];
        for (const u of users) {
            if (quiet.has(+u.user_id) || await isBlocked(ctx, me, u.user_id) || tooSoon(u.user_id + ':' + topic)) { continue; }
            ids.push(u.web_device_id);
        }
        if (!ids.length) { return; }

        const icon = !sender.avatar ? undefined : (/^https?:/.test(sender.avatar) ? sender.avatar : site + '/' + sender.avatar);
        for (let i = 0; i < ids.length; i += 1000) {
            const res = await fetch('https://api.onesignal.com/notifications', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Key ' + conf.web_push_key },
                body: JSON.stringify({
                    app_id: conf.web_push_id, target_channel: 'push', include_subscription_ids: ids.slice(i, i + 1000),
                    headings: { en: title }, contents: { en: text }, url: url, chrome_web_icon: icon,
                    web_push_topic: topic, ttl: 86400, priority: 10
                }),
                signal: AbortSignal.timeout(8000)
            });
            if (!res.ok) { console.error('Chat push refused:', res.status, (await res.text()).slice(0, 200)); }
        }
    } catch (err) {
        console.error('Chat push failed:', err.message);
    }
};
