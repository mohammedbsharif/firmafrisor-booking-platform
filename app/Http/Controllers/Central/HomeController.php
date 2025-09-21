<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Tenant;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Display the central application homepage
     */
    public function index()
    {
        $stats = [
            'total_tenants' => Tenant::count(),
            'active_tenants' => Tenant::where('status', 'active')->count(),
            'trial_tenants' => Tenant::where('status', 'trial')->count(),
        ];

        return view('central.home', compact('stats'));
    }

    /**
     * Display the about page
     */
    public function about()
    {
        return view('central.about');
    }

    /**
     * Display the pricing page
     */
    public function pricing()
    {
        $plans = [
            'basic' => [
                'name' => 'Basic',
                'price' => 299,
                'features' => [
                    'Op til 2 medarbejdere',
                    '100 bookinger/måned',
                    'Online booking system',
                    'E-mail notifikationer',
                    'Grundlæggende rapporter',
                ],
            ],
            'professional' => [
                'name' => 'Professional',
                'price' => 599,
                'features' => [
                    'Op til 10 medarbejdere',
                    'Ubegrænsede bookinger',
                    'Online booking system',
                    'SMS & e-mail notifikationer',
                    'Avancerede rapporter',
                    'Brugerdefineret branding',
                    'Kalender integration',
                ],
            ],
            'enterprise' => [
                'name' => 'Enterprise',
                'price' => 1199,
                'features' => [
                    'Ubegrænsede medarbejdere',
                    'Ubegrænsede bookinger',
                    'Alt fra Professional',
                    'API adgang',
                    'Prioriteret support',
                    'Brugerdefinerede integrationer',
                    'Dediceret success manager',
                ],
            ],
        ];

        return view('central.pricing', compact('plans'));
    }

    /**
     * Display the contact page
     */
    public function contact()
    {
        return view('central.contact');
    }
}