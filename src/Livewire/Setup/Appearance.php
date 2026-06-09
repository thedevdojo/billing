<?php

namespace Devdojo\Billing\Livewire\Setup;

use Illuminate\Support\Facades\Artisan;
use Livewire\Component;

class Appearance extends Component
{
    public $color;

    public $logo_height;

    public array $colors = ['black', 'white', 'red', 'green', 'blue', 'yellow', 'orange', 'pink', 'purple'];

    public function mount()
    {
        $this->color = config('devdojo.billing.style.color');
        $this->logo_height = config('devdojo.billing.style.logo_height');
    }

    public function updatedColor($value)
    {
        $this->updateConfigKeyValue('style.color', $value);
    }

    public function updatedLogoHeight($value)
    {
        $this->updateConfigKeyValue('style.logo_height', $value);
    }

    private function updateConfigKeyValue($key, $value)
    {
        \Config::write('devdojo.billing.'.$key, $value);
        Artisan::call('config:clear');
        $this->js('savedMessageOpen()');
    }

    public function render()
    {
        return view('billing::livewire.setup.appearance');
    }
}
