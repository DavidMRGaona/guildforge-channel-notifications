<?php

declare(strict_types=1);

return [
    'title' => 'Channel notifications',

    // Settings page
    'settings' => [
        'title' => 'Channel notifications',
        'description' => 'Set up the automatic notifications sent to external channels when content is published.',
        'navigation_label' => 'Channel notifications',
        'navigation_group' => 'Settings',

        'tabs' => [
            'telegram' => 'Telegram',
            'discord' => 'Discord',
            'slack' => 'Slack',
            'whatsapp' => 'WhatsApp',
        ],

        'fields' => [
            'enabled' => 'Channel on',
            'bot_token' => 'Bot token',
            'chat_id' => 'Chat ID',
            'webhook_url' => 'Webhook URL',
            'access_token' => 'Access token',
            'phone_number_id' => 'Phone number ID',
            'recipient' => 'Recipient number',
            'recipients' => 'Recipients',
            'whatsapp_webhook_url' => 'Webhook URL',
            'credentials' => 'Credentials',
            'content_types' => 'Content types',
            'content_types_helper' => 'Choose which content types to send to this channel.',
            'templates_section' => 'Message templates',
            'templates_helper' => 'Customize the format of the messages. Placeholders available:',
            'test_content_type' => 'Content type',
            'template_event' => 'Event template',
            'template_article' => 'Article template',
            'template_gallery' => 'Gallery template',
            'template_survey' => 'Survey template',
            'template_forum_discussion' => 'Forum discussion template',
        ],

        'helpers' => [
            'telegram_bot_token' => 'Get the token by creating a bot with @BotFather on Telegram.',
            'telegram_chat_id' => 'ID of the chat, group or channel the notifications are sent to.',
            'discord_webhook_url' => 'Set up a webhook in Edit channel > Integrations > Webhooks.',
            'slack_webhook_url' => 'Set up an incoming webhook in the settings of your Slack workspace.',
            'whatsapp_access_token' => 'Permanent access token of the WhatsApp Business API.',
            'whatsapp_phone_number_id' => 'Phone number ID of the WhatsApp Business API.',
            'whatsapp_recipient' => 'Phone number of the recipient (with the country code, e.g. 34612345678).',
            'whatsapp_recipients' => 'Phone numbers separated by commas (with the country code, e.g. 34612345678, 34698765432).',
            'whatsapp_webhook_url' => 'URL of an external webhook that forwards the notifications (whatsapp-web.js, Baileys, etc.). It can send to groups and communities.',
        ],

        'actions' => [
            'test' => 'Send test',
            'test_success' => 'Test message sent.',
            'test_error' => 'The test message could not be sent: :error',
            'test_failed' => 'The test message could not be sent. Check the channel details and try again.',
            'test_impersonating' => 'No test messages are sent while impersonating.',
            'test_disabled' => 'The channel is off. Turn it on in the form to send the test.',
            'test_missing_fields' => 'These fields of the form are still empty: :fields.',
            'test_missing_whatsapp' => 'Still missing in the form: the webhook URL, or else :fields.',
            'saved' => 'Notification settings saved.',
        ],
    ],

    // What the module tells about the personal data it sends out
    'personal_data' => [
        'label' => 'Announcements on external channels',
        'categories' => [
            'author' => 'Name of whoever signs the articles announced outside the website',
            'author_purpose' => 'To announce what is published on Telegram, Discord, Slack or WhatsApp. What was already sent to a channel cannot be withdrawn from the website, it has to be deleted by hand in the channel',
            'recipients' => 'Phone numbers of those who receive the announcements on WhatsApp and Telegram target chat',
            'recipients_purpose' => 'To send them the announcements. They are not tied to any account or email, so they are not in the copies of personal data and are not deleted with an account: remove them by hand in the settings',
            'forum' => 'Title and excerpt of the announced forum discussions',
            'forum_purpose' => 'To announce the discussion on the channels. The announcement does not carry its author, so it is not in the copies of personal data',
            'images' => 'Images of the announced events, articles and galleries, where people may appear',
            'images_purpose' => 'To go with the announcement on Telegram, Discord, Slack or WhatsApp. They are not tied to any account, so they are not in the copies of personal data. Those already sent are deleted by hand in each channel',
        ],
        'record' => [
            'title' => 'Your name in the article announcements',
            'what_label' => 'What may have been sent',
            'what' => 'Your public name. If you had none or your account was deactivated, the name of the association. Announcements sent by earlier versions may have carried your account name if you had no public name',
            'where_label' => 'Where',
            'where' => 'On the Telegram, Discord, Slack or WhatsApp channels the website had on when it was published',
            'sent_label' => 'Whether it was sent',
            'sent' => 'Unknown: the website keeps no record of what it sends',
            'withdraw_label' => 'How to withdraw it',
            'withdraw' => 'The website cannot withdraw what was already posted on a channel. Ask the association to delete it by hand',
            'articles_label' => 'Articles',
            'no_articles' => 'None with a trace of having been published',
            'scope_label' => 'What may be missing or extra',
            'scope' => 'The list is the articles your account signs today that are or were published with a date. It may miss one published without a date and taken down, deleted or now signed by somebody else, and may include one announced while somebody else signed it',
        ],
    ],

    // Content types
    'content_types' => [
        'event' => 'Events',
        'article' => 'Articles',
        'gallery' => 'Galleries',
        'survey' => 'Surveys',
        'forum_discussion' => 'Forum discussions',
    ],

    // Placeholders
    'placeholders' => [
        'title' => 'Title of the content',
        'excerpt' => 'Excerpt or short description',
        'url' => 'Link to the content',
        'guild_name' => 'Name of the association',
        'image_url' => 'Image URL',
        'tags' => 'Tags of the content',
        'date' => 'Date of the event',
        'end_date' => 'End date of the event',
        'location' => 'Location of the event',
        'price' => 'Price of the event',
        'author' => 'Author of the article',
        'photo_count' => 'Number of photos in the gallery',
        'close_date' => 'When the survey closes',
        'survey_kind' => '"New survey" or "New poll"',
    ],

    // Event price shown in the {price} placeholder
    'prices' => [
        'free' => 'Free',
        'member_and_non_member' => 'Members: :member_price · Non-members: :non_member_price',
        'free_for_members' => 'Members: free · Non-members: :non_member_price',
        'member_only' => 'Members: :member_price',
        'single' => ':price',
    ],

    // General surveys announced when they open (core event GeneralSurveyOpened)
    'surveys' => [
        'no_close_date' => 'No closing date',
        'kind' => [
            'survey' => 'New survey',
            'poll' => 'New poll',
        ],
    ],

    // Permissions
    'permissions' => [
        'notifications' => [
            'manage' => 'Manage channel notifications',
        ],
    ],

    // Default templates
    'defaults' => [
        'telegram' => [
            'event' => "<b>{guild_name}</b> — New event\n\n📌 <b>{title}</b>\n📅 {date} → {end_date}\n📍 {location}\n💰 {price}\n\n{excerpt}\n\n🏷 {tags}\n\n🔗 <a href=\"{url}\">View event</a>",
            'article' => "<b>{guild_name}</b> — New article\n\n📰 <b>{title}</b>\n✍️ {author}\n\n{excerpt}\n\n🏷 {tags}\n\n🔗 <a href=\"{url}\">Read article</a>",
            'gallery' => "<b>{guild_name}</b> — New gallery\n\n📸 <b>{title}</b>\n🖼 {photo_count} photos\n\n{excerpt}\n\n🏷 {tags}\n\n🔗 <a href=\"{url}\">View gallery</a>",
            'survey' => "<b>{guild_name}</b> — {survey_kind}\n\n🗳 <b>{title}</b>\n⏳ Closes: {close_date}\n\n{excerpt}\n\n🔗 <a href=\"{url}\">Answer</a>",
            'forum_discussion' => "<b>{guild_name}</b> — New discussion in the forum\n\n💬 <b>{title}</b>\n\n{excerpt}\n\n🏷 {tags}\n\n🔗 <a href=\"{url}\">View discussion</a>",
        ],
        'discord' => [
            'event' => "📅 {date} → {end_date}\n📍 {location}\n💰 {price}\n\n{excerpt}\n\n🏷 {tags}",
            'article' => "✍️ {author}\n\n{excerpt}\n\n🏷 {tags}",
            'gallery' => "🖼 {photo_count} photos\n\n{excerpt}\n\n🏷 {tags}",
            'survey' => "{survey_kind}\n⏳ Closes: {close_date}\n\n{excerpt}",
            'forum_discussion' => "💬 New discussion in the forum\n\n{excerpt}\n\n🏷 {tags}",
        ],
        'slack' => [
            'event' => "📅 {date} → {end_date}\n📍 {location}\n💰 {price}\n\n{excerpt}\n\n🏷 {tags}",
            'article' => "✍️ {author}\n\n{excerpt}\n\n🏷 {tags}",
            'gallery' => "🖼 {photo_count} photos\n\n{excerpt}\n\n🏷 {tags}",
            'survey' => "{survey_kind}\n⏳ Closes: {close_date}\n\n{excerpt}",
            'forum_discussion' => "💬 New discussion in the forum\n\n{excerpt}\n\n🏷 {tags}",
        ],
        'whatsapp' => [
            'event' => "{guild_name} — New event\n\n📌 {title}\n📅 {date} → {end_date}\n📍 {location}\n💰 {price}\n\n{excerpt}\n\n🏷 {tags}\n\n👉 {url}",
            'article' => "{guild_name} — New article\n\n📰 {title}\n✍️ {author}\n\n{excerpt}\n\n🏷 {tags}\n\n👉 {url}",
            'gallery' => "{guild_name} — New gallery\n\n📸 {title}\n🖼 {photo_count} photos\n\n{excerpt}\n\n🏷 {tags}\n\n👉 {url}",
            'survey' => "{guild_name} — {survey_kind}\n\n🗳 {title}\n⏳ Closes: {close_date}\n\n{excerpt}\n\n👉 {url}",
            'forum_discussion' => "{guild_name} — New discussion in the forum\n\n💬 {title}\n\n{excerpt}\n\n🏷 {tags}\n\n👉 {url}",
        ],
    ],

    // Slack message
    'slack' => [
        'view_more' => 'See more',
    ],

    // Test notification
    'test' => [
        'event' => [
            'title' => 'Warhammer 40K tournament',
            'excerpt' => 'Big Warhammer tournament with prizes for the top three.',
            'date' => '15/03/2026 10:00',
            'end_date' => '16/03/2026 20:00',
            'location' => 'The association\'s venue',
            'price' => '10,00 €',
            'tags' => 'warhammer, tournament, 40K',
        ],
        'article' => [
            'title' => 'Chronicle of the last session',
            'excerpt' => 'Epic summary of the last roleplaying session, in which the party faced the dragon.',
            'author' => 'The game master',
            'tags' => 'chronicle, roleplaying, session',
        ],
        'gallery' => [
            'title' => 'Photos of the last event',
            'excerpt' => 'The best photos of the weekend tournament.',
            'photo_count' => '24',
            'tags' => 'photos, tournament, gallery',
        ],
        'survey' => [
            'title' => 'Opening hours of the venue',
            'excerpt' => 'We want to know which days and times suit you best for opening the venue.',
            'close_date' => '15/03/2026 20:00',
        ],
        'forum_discussion' => [
            'title' => 'Looking for a group for a roleplaying campaign',
            'excerpt' => 'We are starting a new campaign and need one more player.',
            'tags' => 'general, roleplaying',
        ],
    ],
];
