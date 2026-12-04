<?php

namespace Webkul\MasterDataManagement\Support;

final class Platform
{
    /**
     * The platform module key this package registers under `platform_modules`.
     */
    public const string MODULE = 'mdm';

    /**
     * The PIM module key; attribute-bound features need it switched on.
     */
    public const string PIM = 'pim';
}
