<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\ProfileEmailController;

/** Mini App ichida email qo'shish va kod bilan tasdiqlash (qoidalar saytdagidek). */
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
}
