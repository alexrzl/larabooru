<?php

/**
 * Posts section texts (TZ_AI.md phase 9): upload, post card, voting, reports, post tags.
 *
 * Keys look like `posts.upload_title`; shared buttons and statuses stay in `common`.
 */
return [

    'upload' => 'Upload',
    'upload_drop_hint' => 'Drop a file here or click to choose',
    'upload_limits' => 'Images: up to :image · video: up to :video',
    'upload_too_large' => 'The file exceeds the allowed size (:size).',
    'upload_progress' => 'Uploading: :percent%',
    'upload_submit' => 'Upload',
    'source' => 'Source',
    'rating' => 'Rating',
    // Value labels (V12.5): rating and visibility use booru terms.
    'rating_values' => [
        'safe' => 'Safe',
        'questionable' => 'Questionable',
        'explicit' => 'Explicit',
    ],
    'visibility' => [
        'public' => 'Public',
        'unlisted' => 'Unlisted',
        'private' => 'Private',
    ],
    'tags_placeholder' => 'Add a tag…',
    'favorites_empty' => 'No favorites yet',
    'upload_title' => 'Upload a post',
    'upload_modal_hint' => 'The file is processed in the queue: preview, sample, frames',
    'edit_modal_hint' => 'Edit post metadata',
    'tab_basic' => 'General',
    'tags_edit_hint' => 'Aliases and implications are applied automatically',
    'delete_confirm' => 'The post and its files will be deleted. This cannot be undone.',
    'fresh' => 'Fresh',
    'post_card_label' => 'Post #:id — rating: :rating',
    'id' => 'Id',
    'size' => 'Size',
    'likes' => 'Likes',
    'options' => 'Options',
    'previous' => 'Previous',
    'next' => 'Next',
    'download_full' => 'Download larger version',
    'download_png' => 'Download PNG',
    'all_tags' => 'all (:count)',
    'processing_title' => 'Processing upload',
    'processing_hint' => 'the media is still being prepared and the page will refresh automatically. If “Public” was selected, the post stays hidden from the feed until processing finishes.',
    'best_week' => 'Best of the week',
    'best_month' => 'Best of the month',
    'sort_newest' => 'Newest',
    'sort_score' => 'By score',
    'sort_favorites' => 'By favorites',
    'related_tags' => 'Related tags',
    'related_posts' => 'Related posts',
    'vote_up' => 'Upvote',
    'vote_down' => 'Downvote',
    'vote_remove' => 'Withdraw vote',
    'favorite' => 'Add to favorites',
    'unfavorite' => 'Remove from favorites',
    'flag' => 'Report',
    'flag_reason' => 'Reason',
    'flag_send' => 'Send report',
    'notes' => 'Notes',
    'add_notes' => 'Add notes',
    'manage_notes' => 'Manage notes',
    'tag_history' => 'Tag history',
    'file_size' => 'Size',
    'favorites_count' => 'Favorites',
    'job_progress_toast' => 'Processing (:type): :progress%',
    'search_too_many_terms' => 'Too many search conditions: :max maximum.',

];
