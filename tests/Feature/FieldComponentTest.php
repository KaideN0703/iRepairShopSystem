<?php

namespace Tests\Feature;

use Tests\TestCase;

class FieldComponentTest extends TestCase
{
    public function test_renders_validation_error_for_array_style_name_and_marks_control_invalid(): void
    {
        $this->withViewErrors(['devices.0.serial' => 'Enter the serial number.']);

        $view = $this->blade('<x-field label="Serial" name="devices[0][serial]" hint="On the SIM tray" />');

        $view->assertSee('id="devices-0-serial"', false);
        $view->assertSee('aria-invalid="true"', false);
        $view->assertSee('aria-describedby="devices-0-serial-hint devices-0-serial-error"', false);
        $view->assertSee('<p id="devices-0-serial-error" class="fld-error" role="alert">Enter the serial number.</p>', false);
    }

    public function test_does_not_mark_control_invalid_without_an_error_for_its_name(): void
    {
        $this->withViewErrors(['other_field' => 'Unrelated error.']);

        $view = $this->blade('<x-field label="Supplier name" name="name" />');

        $view->assertSee('<label for="name">Supplier name</label>', false);
        $view->assertDontSee('aria-invalid', false);
        $view->assertDontSee('aria-describedby', false);
        $view->assertDontSee('Unrelated error.');
    }
}
