<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Display the tenant home page (customer booking portal)
     */
    public function index()
    {
        // For testing, we'll get the test salon manually
        $salon = \App\Models\Central\Tenant::where('slug', 'test-salon')->first();

        // Get some basic data for the homepage
        $services = collect([
            ['name' => 'Klipning', 'price' => 350, 'duration' => 45],
            ['name' => 'Klipning + Vask', 'price' => 450, 'duration' => 60],
            ['name' => 'Farvning', 'price' => 650, 'duration' => 120],
            ['name' => 'Highlights', 'price' => 850, 'duration' => 150],
            ['name' => 'Permanent', 'price' => 550, 'duration' => 90],
        ]);

        $staff = collect([
            ['name' => 'Maria Hansen', 'speciality' => 'Klipning & Styling'],
            ['name' => 'Julie Nielsen', 'speciality' => 'Farvning & Highlights'],
            ['name' => 'Anna Larsen', 'speciality' => 'Bryllup & Events'],
        ]);

        return view('tenant.home', compact('salon', 'services', 'staff'));
    }
}