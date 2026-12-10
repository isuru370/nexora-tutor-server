<?php

namespace Tests;

use App\Services\Sms\SmsService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Fakes\FakeSms;

abstract class TestCase extends BaseTestCase
{
    protected FakeSms $sms;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSms;
        $this->app->instance(SmsService::class, $this->sms);
    }
}
