<?php

/* Short status and error messages the storefront controllers return after an action. */
return [
    'cart' => [
        'added' => 'Added to cart',
        'updated' => 'Cart updated',
        'removed' => 'Item removed',
        'cleared' => 'Cart cleared',
        'empty' => 'Your cart is empty. Add something first.',
    ],
    'wishlist' => [
        'added' => 'Saved to favorites',
        'removed' => 'Removed from favorites',
        'cleared' => 'Favorites cleared',
        'moved' => ':count item moved to cart|:count items moved to cart',
    ],
    'order' => [
        'placed' => 'Order :number placed. Thank you!',
        'updated' => 'Order :number updated.',
        'cancelled' => 'Order :number cancelled.',
        'not_cancellable' => 'This order can no longer be cancelled.',
        'reordered' => ':count item added to your cart.|:count items added to your cart.',
        'reorder_none' => 'None of these items are available right now.',
    ],
    'location' => [
        'failed' => 'Could not detect your city. Please try again.',
    ],
    'comment' => [
        'deleted' => 'Comment deleted.',
        'posted' => 'Thank you, your comment was posted.',
    ],
    'profile' => [
        'updated' => 'Profile updated.',
        'password' => 'Password changed.',
        'photo_updated' => 'Profile photo updated.',
        'photo_removed' => 'Profile photo removed.',
    ],
    'auth' => [
        'failed' => 'These credentials do not match our records.',
        'welcome' => 'Welcome to FoodMart! Verify your email from your profile to finish setting up your account.',
        'welcome_code' => 'Welcome to FoodMart! We sent a 6-digit code to :email.',
        'code_sent' => 'We sent a 6-digit code to :email.',
        'code_required' => 'Enter the 6-digit code from the email.',
        'code_invalid' => 'That code is invalid or has expired. You can request a new one.',
        'social_cancelled' => 'Sign in with :provider was cancelled.',
        'social_failed' => 'Could not sign in with :provider. Please try again.',
    ],
    'email' => [
        'already_verified' => 'This is already your verified email.',
        'verified' => 'Your email is verified.',
        'merged' => 'Accounts merged. Your orders, cart and favorites are now in one account.',
        'telegram_conflict' => 'Both accounts are connected to different Telegram accounts. Disconnect Telegram on one of them first.',
        'taken' => 'This email already belongs to another account, so it cannot be added here.',
    ],
    'telegram' => [
        'staff' => 'Staff and partner accounts cannot be connected to Telegram.',
        'not_configured' => 'The Telegram bot is not configured yet.',
        'saved' => 'Telegram settings saved.',
        'disconnected' => 'Telegram disconnected.',
        'signed_in' => 'Signed in with Telegram.',
    ],
];
