<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\ProfileEmailController;

/** Mini App ichida email qo'shish, kod bilan tasdiqlash va hisoblarni birlashtirish (qoidalar saytdagidek). */
class EmailController extends ProfileEmailController
{
    protected function profileRoute(): string
    {
        return 'tma.profile';
    }

    protected function verifyRoute(): string
    {
        return 'tma.profile.email.verify';
    }

    protected function verifyView(): string
    {
        return 'tma.email-verify';
    }

    protected function mergeRoute(): string
    {
        return 'tma.profile.email.merge';
    }

    protected function mergeConfirmRoute(): string
    {
        return 'tma.profile.email.merge.confirm';
    }

    protected function mergeView(): string
    {
        return 'tma.account-merge';
    }
}
