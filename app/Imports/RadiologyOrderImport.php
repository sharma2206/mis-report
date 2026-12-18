<?php

namespace App\Imports;

class RadiologyOrderImport extends LabOrderImport
{
    protected const SERVICE = 'service_item_name';
    protected const DATE = 'booking_date_time';
}
