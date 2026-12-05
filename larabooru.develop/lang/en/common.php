<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Common Language Lines
    |--------------------------------------------------------------------------
    |
    | Shared interface strings (TZ_AI 1.3): buttons, navigation, statuses.
    | Used in Svelte via $t('common.welcome') — see resources/js/stores/locale.ts.
    |
    */

    'welcome' => 'Welcome',

    'home' => 'Home',
    'dashboard' => 'Dashboard',
    'save' => 'Save',
    'cancel' => 'Cancel',
    'create' => 'Create',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'search' => 'Search',
    'users' => 'Users',
    'hidden_posts' => 'Hidden posts',
    'actions' => 'Actions',
    'back' => 'Back',
    'close' => 'Close',
    'confirm' => 'Confirm',
    'empty' => 'Nothing here yet',
    'show_more' => 'Show more',
    'loading' => 'Loading…',

    'yes' => 'Yes',
    'no' => 'No',
    'error' => 'Error',
    'request_failed' => 'The request failed. Please try again.',
    'forbidden' => 'Insufficient permissions',
    'success' => 'Done',
    'account_banned' => 'Your account has been banned.',
    'ip_banned_notice' => 'Access from your IP address is blocked.',
    'email_not_verified' => 'Verify your e-mail address to sign in.',
    'tags' => 'Tags',
    'visibility' => 'Visibility',
    'upload_queued' => 'File accepted: the post is being processed.',
    'upload_duplicate' => 'This file has already been uploaded (MD5 duplicate).',

    // Real-time (TZ_DEVELOPER.md 6): new direct message toast.
    'dmail_received' => 'New message from :name',

    // Pagination (ui/Pagination, ADR-0009 — cursor-based).
    'pagination_prev' => 'Previous',
    'pagination_next' => 'Next',
    'pagination_label' => 'Pagination',

    // Tags (TagInput/TagPill, ADR-0010).

    // Color schemes (ADR-0022).
    'color_scheme_title' => 'Color scheme',
    'color_scheme_description' => 'Interface palette: every scheme has a day and a night variant',
    'color_scheme_default' => 'Default',
    'color_scheme_aria' => 'Choose a color scheme',

    // Day/night mode (AppearanceTabs).
    'appearance_label' => 'Mode: day, night, or system',
    'appearance_light' => 'Day',
    'appearance_dark' => 'Night',
    'appearance_system' => 'System',

    // Theme switcher in the user menu (available to any signed-in user).
    'theme' => 'Theme',
    'theme_all_schemes' => 'All schemes',

    // Post pages (AI phase 7.3, 7.6, 7.9).
    'posts' => 'Posts',
    'posts_empty' => 'No posts found',
    'posts_empty_hint' => 'Change the filters or upload the first post',
    'favorites' => 'Favorites',
    'any' => 'Any',
    'sort' => 'Sort',
    'apply' => 'Apply',
    'reset' => 'Reset',
    'reset_all' => 'Reset all',
    'comments' => 'Comments',
    'comments_empty' => 'No comments yet',
    'comment_placeholder' => 'Your comment',
    'comment_add' => 'Send',
    'comment_added' => 'Comment added',
    'notifications' => 'Notifications',
    'edited' => 'edited',
    'notifications_empty' => 'Nothing here yet',
    'notifications_read_all' => 'Mark all read',
    'notifications_all' => 'All notifications',
    'notifications_filter_all' => 'All',
    'notifications_filter_unread' => 'Unread',
    'notifications_mark_read' => 'Mark as read',
    'notification_comment_reply' => 'replied to your comment',
    'notification_forum_reply' => 'replied in a forum topic',
    'comment_reply' => 'Reply',
    'comment_reply_to' => 'reply to comment',
    'comment_reply_cancel' => 'Cancel reply',
    'comment_parent_invalid' => 'Cannot reply to a comment from another post',
    'forum_reply_dmail_subject' => 'Someone replied to you on the forum',
    'forum_reply_dmail_body' => 'There is a reply to your post: ":excerpt"'."\n".'Open the topic: :url',
    'comment_reply_dmail_subject' => 'Someone replied to your comment',
    'comment_reply_dmail_body' => 'There is a reply to your comment: ":excerpt"'."\n".'Open the post: :url',
    'vote_own_post' => 'You cannot vote for your own post.',
    'vote_already' => 'You have already voted for this post. Withdraw the vote first.',
    'vote_unavailable' => 'You can only vote for a published post.',
    'flag_sent' => 'Report sent to moderators',
    'flag_already' => 'You have already reported this post — the report is under review.',
    'flag_already_resolved' => 'This report is already closed.',
    'note_saved' => 'Note saved',
    'note_invalid_geometry' => 'Invalid note geometry (coordinates 0..1, the rectangle must stay inside the image).',
    'status' => 'Status',
    'created_at' => 'Created',
    'saved' => 'Changes saved',
    'deleted' => 'Deleted',
    'unsaved_changes' => 'You have unsaved changes',
    'unsaved_changes_hint' => 'If you close this window now, your input will be lost.',
    'discard_changes' => 'Close without saving',
    'keep_editing' => 'Keep editing',

    // Tags and artists (AI phase 7.4, 7.5).
    'tag_category' => [
        'general' => 'General',
        'artist' => 'Artist',
        'copyright' => 'Copyright',
        'character' => 'Character',
        'meta' => 'Meta',
    ],
    'tag_manage' => 'Tag management',
    'tag_name_required' => 'Tag name cannot be empty.',
    'tag_protected' => 'The tag is protected from automatic changes',
    'tag_name_taken' => 'A tag with this name already exists.',
    'tag_alias_cycle' => 'Alias cycle: a tag cannot point to itself through a chain.',
    'alias_already_approved' => 'This alias is already approved.',
    'implication_already_approved' => 'This implication is already approved.',
    'alias_created' => 'Alias suggested',
    'implication_created' => 'Implication suggested',
    'approve' => 'Approve',
    'pending' => 'Pending',
    'reason' => 'Reason',
    'posts_count' => 'Posts',
    'is_ambiguous' => 'Ambiguous',
    'artists' => 'Artists',
    'artists_empty' => 'No artists found',
    'artist_search_placeholder' => 'Artist name…',
    'artist_urls' => 'Links',
    'artist_alias_of' => 'Alias of',
    'artist_group' => 'Group',
    'artist_edit' => 'Edit artist',
    'url_add' => 'Add a link',

    // Forum, pools, moderation (AI phase 7.6–7.9).
    'title' => 'Title',
    'name' => 'Name',
    'description' => 'Description',
    'is_public' => 'Public',
    'forum' => 'Forum',
    'lock' => 'Lock topic',
    'pools' => 'Pools',
    'post_id_hint' => 'Post ID or ULID',
    'post_not_found' => 'Post not found',
    'comments_moderation' => 'Comment moderation',
    'notes_moderation' => 'Note moderation',
    'spam' => 'Spam',
    'not_spam' => 'Not spam',
    'moderate' => 'Moderate',
    'active' => 'Active',
    'duplicate_url' => 'This link is already added.',

    'url_not_allowed' => 'This URL cannot be used.',

    'more' => 'More',

    'author' => 'Author',
    'anonymous' => 'Anonymous',

    // Admin (AI phase 7.11).
    'admin' => 'Admin',
    'admin_users' => 'Users',
    'admin_bans' => 'Bans',
    'admin_ip_bans' => 'IP bans',
    'user_banned' => 'User banned',
    'artist_merge_self' => 'You cannot merge an artist with itself.',
    'ban_self' => 'You cannot ban yourself.',
    'user_unbanned' => 'Ban lifted',
    'ip_banned' => 'IP address banned',
    'ip_unbanned' => 'IP ban lifted',
    'role' => 'Role',
    'flagged_posts' => 'Reports',
    'analytics' => 'Analytics',
    'jobs' => 'Queue jobs',
    'settings' => 'Settings',
    'site_settings' => 'Site settings',
    'logout' => 'Log out',
    'account' => 'Account',
    'moderation' => 'Moderation',

    // Profile and DMail (AI phase 7.2, 7.10).
    'profile' => 'Profile',
    'handle' => 'Handle',
    'handle_hint' => 'Latin letters, digits, _ . - ; 3–32 characters. Used for search and mentions',
    'roles' => 'Roles',
    'registered_at' => 'Registered',
    'subscriptions_hint' => 'Saved tag searches',
    'dmails' => 'Direct messages',
    'subject' => 'Subject',
    'message' => 'Message',
    'send_message' => 'Send',
    'sending' => 'Sending…',
    'comment_sent_hint' => 'Comment sent — it will appear shortly',
    'message_sent_hint' => 'Message sent',
    'recipient' => 'Recipient',
    'recipient_id_hint' => 'User ID',
    'recipient_search_placeholder' => 'Start typing a name…',
    'unread' => 'Unread',
    'reply' => 'Reply',
    'dmail_sent' => 'Message sent',
    'dmail_self' => 'You cannot message yourself',
    'dmail_recipient_off' => 'This user has disabled direct messages',
    'avatar_failed' => 'The avatar could not be processed — try another file.',

    // Interface chrome (V17) and the unread badge (V14).
    'navigation' => 'Navigation',
    'skip_to_content' => 'Skip to content',
    'toggle_sidebar' => 'Toggle sidebar',
    'breadcrumb' => 'Breadcrumb',
    'preview' => 'Preview',
    'account_unread' => 'Account, unread messages: :count',
    'notifications_unread' => 'Notifications, unread: :count',

    'footer' => '© :year Larabooru',
    'repository' => 'Repository',
    'documentation' => 'Documentation',

];
