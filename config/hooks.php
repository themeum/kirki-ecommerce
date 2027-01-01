<?php

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Hooks\Actions\AddWpHeadMeta;
use Kirki\Ecommerce\App\Hooks\Actions\CustomizeAdminBar;
use Kirki\Ecommerce\App\Hooks\Actions\EnqueueSiteScripts;
use Kirki\Ecommerce\App\Hooks\Actions\MergeGuestOrder;
use Kirki\Ecommerce\App\Hooks\Actions\RenderLoginConsents;
use Kirki\Ecommerce\App\Hooks\Actions\RenderRegisterConsents;
use Kirki\Ecommerce\App\Hooks\Actions\RepairCurrencySyncSchedule;
use Kirki\Ecommerce\App\Hooks\Filters\AddProductRobots;
use Kirki\Ecommerce\App\Hooks\Filters\PageIdentifier;
use Kirki\Ecommerce\App\Hooks\Filters\ReplaceSiteTitle;
use Kirki\Ecommerce\App\Hooks\Filters\PageInlineScript;
use Kirki\Ecommerce\App\Hooks\Filters\ValidateLoginConsents;
use Kirki\Ecommerce\App\Hooks\Filters\ValidateRegisterConsents;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\AddListingMenuBoxes;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\ConnectListingMenuItem;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\EnqueueAdminScripts;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\RedirectToOnboarding;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\RemoveDeletedSitePageSetting;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\RemoveDuplicateSubmenu;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\ResetEmailVerificationOnEmailChange;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\SendCustomerNewAccountEmail;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\SMTPConfig;
use Kirki\Ecommerce\App\Wordpress\Hooks\Actions\SyncCustomerEmailFromWordPressUser;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\EnableShopPageExcerpt;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\InjectPaymentGatewayUpdates;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\MailFromEmail;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\MailFromName;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\PaymentGatewayPluginInformation;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\SendCustomerPasswordResetEmail;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\SuppressCoreNewUserEmail;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\UpdateListingMenuItems;
use Kirki\Ecommerce\App\Wordpress\Hooks\Filters\VerifyPaymentGatewayPackage;
use Kirki\Ecommerce\Framework\Wordpress\Hooks\Actions\RegisterAdminMenu;
use Kirki\Ecommerce\Framework\Wordpress\Hooks\Actions\RegisterRestApi;

return [
    'actions' => [
        RegisterAdminMenu::class,
        EnqueueAdminScripts::class,
        EnqueueSiteScripts::class,
        RemoveDuplicateSubmenu::class,
        RedirectToOnboarding::class,
        RegisterRestApi::class,
        AddWpHeadMeta::class,
        CustomizeAdminBar::class,
        SMTPConfig::class,
        MergeGuestOrder::class,
        RenderLoginConsents::class,
        RenderRegisterConsents::class,
        SyncCustomerEmailFromWordPressUser::class,
        ResetEmailVerificationOnEmailChange::class,
        SendCustomerNewAccountEmail::class,
        RepairCurrencySyncSchedule::class,
        RemoveDeletedSitePageSetting::class,
        AddListingMenuBoxes::class,
        ConnectListingMenuItem::class,
    ],
    'filters' => [
        ReplaceSiteTitle::class,
        AddProductRobots::class,
        PageIdentifier::class,
        PageInlineScript::class,
        MailFromEmail::class,
        MailFromName::class,
        ValidateLoginConsents::class,
        ValidateRegisterConsents::class,
        SendCustomerPasswordResetEmail::class,
        SuppressCoreNewUserEmail::class,
        EnableShopPageExcerpt::class,
        InjectPaymentGatewayUpdates::class,
        PaymentGatewayPluginInformation::class,
        VerifyPaymentGatewayPackage::class,
        UpdateListingMenuItems::class,
    ],
];
