<?php

namespace Kirki\Ecommerce\App\Constants\Hooks;

defined('ABSPATH') || exit;

/**
 * Names of WordPress core hooks the plugin attaches to, extending the framework hook list.
 *
 * @since 1.0.0
 */
class WPHookNames extends \Kirki\Ecommerce\Framework\Wordpress\Constants\HookNames
{
    public const WP_HEAD = 'wp_head';
    public const WP_ROBOTS = 'wp_robots';
    public const LOGIN_FORM = 'login_form';
    public const REGISTER_FORM = 'register_form';
    public const DISPLAY_POST_STATES = 'display_post_states';
    public const PRE_GET_DOCUMENT_TITLE = 'pre_get_document_title';
    public const AUTHENTICATE = 'authenticate';
    public const REGISTRATION_ERRORS = 'registration_errors';
    public const ADMIN_BAR_MENU = 'admin_bar_menu';
    public const USE_BLOCK_EDITOR_FOR_POST = 'use_block_editor_for_post';    
    public const BLOCK_CATEGORIES_ALL = 'block_categories_all';
    public const BLOCK_CORE_NAVIGATION_LISTABLE_BLOCKS = 'block_core_navigation_listable_blocks';
    public const PROFILE_UPDATE = 'profile_update';
    public const USER_REGISTER = 'user_register';
    public const DELETED_POST = 'deleted_post';
    public const SEND_RETRIEVE_PASSWORD_EMAIL = 'send_retrieve_password_email';
    public const WP_SEND_NEW_USER_NOTIFICATION_TO_USER = 'wp_send_new_user_notification_to_user';
    public const PRE_SET_SITE_TRANSIENT_UPDATE_PLUGINS = 'pre_set_site_transient_update_plugins';
    public const PLUGINS_API = 'plugins_api';
    public const UPGRADER_PRE_DOWNLOAD = 'upgrader_pre_download';
    public const ADMIN_HEAD_NAV_MENUS = 'admin_head-nav-menus.php';
    public const WP_UPDATE_NAV_MENU_ITEM = 'wp_update_nav_menu_item';
    public const WP_GET_NAV_MENU_ITEMS = 'wp_get_nav_menu_items';
}
