<?php

namespace Devdojo\Billing\Livewire\Setup;

use Illuminate\Support\Facades\Artisan;
use Livewire\Component;

class Language extends Component
{
    public $header;

    public $description;

    public $sidebar_description;

    public $notification;

    public function mount()
    {
        $this->header = config('devdojo.billing.language.subscriptions.header');
        $this->description = config('devdojo.billing.language.subscriptions.description');
        $this->sidebar_description = config('devdojo.billing.language.subscriptions.sidebar_description');
        $this->notification = config('devdojo.billing.language.subscriptions.notification');
    }

    public function updatedHeader($value)
    {
        $this->updateConfigKeyValue('subscriptions.header', $value);
    }

    public function updatedDescription($value)
    {
        $this->updateConfigKeyValue('subscriptions.description', $value);
    }

    public function updatedSidebarDescription($value)
    {
        $this->updateConfigKeyValue('subscriptions.sidebar_description', $value);
    }

    public function updatedNotification($value)
    {
        $this->updateConfigKeyValue('subscriptions.notification', $value);
    }

    private function updateConfigKeyValue($key, $value)
    {
        \Config::write('devdojo.billing.language.'.$key, $value);
        Artisan::call('config:clear');
        $this->js('savedMessageOpen()');
    }

    public function render()
    {
        return view('billing::livewire.setup.language');
    }
}
