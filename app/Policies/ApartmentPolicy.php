<?php

namespace App\Policies;

use App\Policies\Concerns\AdminOnlyByDefault;

/** Apartmentlarni faqat admin boshqaradi (AdminOnlyByDefault: boshqa rollar hech narsa qila olmaydi). */
class ApartmentPolicy
{
    use AdminOnlyByDefault;
}
