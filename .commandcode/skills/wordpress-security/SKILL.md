# Skill: WordPress Security

Apply WordPress security patterns to every input, output, and privileged action.

## When to use

Every time you handle user input, render HTML, run AJAX, save meta, or touch attachments.

## Sanitize on write

| Input type | Function |
|------------|----------|
| Plain text | `sanitize_text_field()` |
| Textarea | `sanitize_textarea_field()` |
| HTML | `wp_kses_post()` |
| Integer ID | `intval()` |
| Array of IDs | `array_map( 'intval', $ids )` |
| URL | `esc_url_raw()` |
| Email | `sanitize_email()` |

## Escape on output

| Output type | Function |
|-------------|----------|
| Attribute | `esc_attr()` |
| URL | `esc_url()` |
| HTML | `esc_html()` or `wp_kses_post()` |
| JS | `esc_js()` |
| CSS | `esc_html()` |

## AJAX and writes

1. Verify nonce with `check_ajax_referer( 'arge_ajax_nonce', 'nonce', false )`.
2. Verify capability with `current_user_can( 'edit_post', $post_id )` or `current_user_can( 'upload_files' )`.
3. Return `wp_send_json_error()` on failure, `wp_send_json_success()` on success.
4. Never trust `$_POST` data; sanitize everything.

## Attachment checks

- Before editing an attachment, check `current_user_can( 'edit_post', $attachment_id )`.
- Before reading a field on the frontend, check the user can view the post with `is_post_publicly_viewable()` or `current_user_can( 'read_post', $post_id )`.

## Nonce pattern

```php
wp_nonce_field( 'arge_ajax_nonce', 'arge_nonce' );
```

```php
if ( ! check_ajax_referer( 'arge_ajax_nonce', 'nonce', false ) ) {
    wp_send_json_error( __( 'Invalid nonce.', 'acf-repeater-gallery-extended' ), 403 );
}
```

## Capability pattern

```php
$post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
if ( ! current_user_can( 'edit_post', $post_id ) ) {
    wp_send_json_error( __( 'Insufficient permissions.', 'acf-repeater-gallery-extended' ), 403 );
}
```
