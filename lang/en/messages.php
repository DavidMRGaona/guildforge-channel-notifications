<?php

declare(strict_types=1);

return [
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

    'slack' => [
        'view_more' => 'See more',
    ],
];
