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

    'app_name' => 'Moebooru',
    'welcome' => 'Welcome',

    'dashboard' => 'Dashboard',
    'save' => 'Save',
    'cancel' => 'Cancel',
    'create' => 'Create',
    'edit' => 'Edit',
    'delete' => 'Delete',
    'search' => 'Search',
    'actions' => 'Actions',
    'back' => 'Back',
    'close' => 'Close',
    'confirm' => 'Confirm',
    'loading' => 'Loading…',
    'empty' => 'Nothing here yet',

    'yes' => 'Yes',
    'no' => 'No',
    'error' => 'Error',
    'success' => 'Done',
    'account_banned' => 'Your account has been banned.',
    'upload_drop_hint' => 'Drop a file here or click to choose',
    'upload_limits' => 'Images: up to :image · video: up to :video',
    'upload_submit' => 'Upload',
    'tags' => 'Tags',
    'source' => 'Source',
    'rating' => 'Rating',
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
    'tags_placeholder' => 'Add a tag…',
    'tags_remove' => 'Remove tag :name',
    'tags_suggestions' => 'Tag suggestions',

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

    // Post pages (AI phase 7.3, 7.6, 7.9).
    'posts' => 'Posts',
    'posts_empty' => 'No posts found',
    'posts_empty_hint' => 'Change the filters or upload the first post',
    'favorites' => 'Favorites',
    'favorites_empty' => 'No favorites yet',
    'upload_title' => 'Upload a post',
    'any' => 'Any',
    'sort' => 'Sort',
    'sort_newest' => 'Newest',
    'sort_score' => 'By score',
    'sort_favorites' => 'By favorites',
    'apply' => 'Apply',
    'related_tags' => 'Related tags',
    'related_posts' => 'Related posts',
    'comments' => 'Comments',
    'comments_empty' => 'No comments yet',
    'comment_placeholder' => 'Your comment',
    'comment_add' => 'Send',
    'comment_added' => 'Comment added',
    'vote_up' => 'Upvote',
    'vote_down' => 'Downvote',
    'favorite' => 'Add to favorites',
    'unfavorite' => 'Remove from favorites',
    'flag' => 'Report',
    'flag_reason' => 'Reason',
    'flag_send' => 'Send report',
    'flag_sent' => 'Report sent to moderators',
    'notes' => 'Notes',
    'note_add' => 'Add a note',
    'note_type' => 'Note type',
    'note_body' => 'Text',
    'note_saved' => 'Note saved',
    'tag_history' => 'Tag history',
    'status' => 'Status',
    'created_at' => 'Created',
    'file_size' => 'Size',
    'favorites_count' => 'Favorites',
    'saved' => 'Changes saved',
    'deleted' => 'Deleted',

    // Tags and artists (AI phase 7.4, 7.5).
    'tag_category' => [
        'general' => 'General',
        'artist' => 'Artist',
        'copyright' => 'Copyright',
        'character' => 'Character',
        'meta' => 'Meta',
    ],
    'tags_empty' => 'No tags found',
    'tag_search_placeholder' => 'Tag name or prefix…',
    'tag_sort_name' => 'By name',
    'tag_sort_post_count' => 'By posts',
    'tag_manage' => 'Tag management',
    'tag_related' => 'Related tags',
    'tag_aliases' => 'Aliases',
    'tag_implications' => 'Implications',
    'tag_posts' => 'Posts with this tag',
    'alias_target' => 'Target tag',
    'alias_create' => 'Suggest an alias',
    'alias_created' => 'Alias suggested',
    'alias_pending' => 'Pending review',
    'implication_create' => 'Suggest an implication',
    'implication_created' => 'Implication suggested',
    'predicate' => 'From tag',
    'consequent' => 'To tag',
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
    'forum_new_topic' => 'New topic',
    'forum_reply' => 'Reply',
    'forum_locked' => 'Topic is locked',
    'forum_topic_locked' => 'This topic is locked for replies',
    'forum_sticky' => 'Sticky',
    'lock' => 'Lock topic',
    'replies' => 'Replies',
    'pools' => 'Pools',
    'pools_empty' => 'No pools found',
    'pool_new' => 'New pool',
    'pool_posts' => 'Pool posts',
    'add_to_pool' => 'Add a post',
    'post_id_hint' => 'Post ULID',
    'post_not_found' => 'Post not found',
    'comments_moderation' => 'Comment moderation',
    'notes_moderation' => 'Note moderation',
    'spam' => 'Spam',
    'not_spam' => 'Not spam',
    'moderate' => 'Moderate',
    'active' => 'Active',
    'author' => 'Author',

    'footer' => '© :year Moebooru',

];
