<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\User;
use App\Models\PricingTier; // Προσθήκη του μοντέλου
use App\Mail\WelcomeUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRules;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

use Inertia\Inertia;

class UserController extends Controller
{
    /**
     * Display a listing of the users.
     */
    public function index(Request $request)
    {
        // Φόρτωση της σχέσης pricingTier
        $query = User::with('pricingTier')->latest();

        // Search functionality
        if ($request->filled('search')) {
            $searchTerm = $request->input('search');
            $query->where(function ($q) use ($searchTerm) {
                $q->where('name', 'LIKE', "%{$searchTerm}%")
                    ->orWhere('email', 'LIKE', "%{$searchTerm}%");
            });
        }

        // Filter by role
        if ($request->filled('role')) {
            $query->where('role', $request->input('role'));
        }

        // ΝΕΟ: Filter by Pricing Tier
        if ($request->filled('pricing_tier_id')) {
            $tierId = $request->input('pricing_tier_id');
            // Αν επιλέξει "Default", ψάχνουμε χρήστες χωρίς tier (null)
            if ($tierId === 'default') {
                $query->whereNull('pricing_tier_id');
            } else {
                $query->where('pricing_tier_id', $tierId);
            }
        }

        $users = $query->paginate(15)
            ->withQueryString()
            ->through(fn($user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'pricing_tier' => $user->pricingTier ? [
                    'name' => $user->pricingTier->name,
                    'discount_percentage' => $user->pricingTier->discount_percentage,
                ] : null,
                'created_at' => $user->created_at->format('Y-m-d H:i:s'),
            ]);

        return Inertia::render('dashboard/users/Index', [
            'users' => $users,
            // Προσθήκη του pricing_tier_id στα φίλτρα που επιστρέφονται
            'filters' => $request->only(['search', 'role', 'pricing_tier_id']), 
            'userRoles' => auth()->user()->assignableRoles(),
            // ΝΕΟ: Στέλνουμε τις βαθμίδες για το dropdown του φίλτρου
            'pricingTiers' => PricingTier::orderBy('discount_percentage')->get(), 
        ]);
    }

    /**
     * Show the form for creating a new user.
     */
    public function create()
    {
        return Inertia::render('dashboard/users/Create', [
            'userRoles' => auth()->user()->assignableRoles(),
            // Στέλνουμε τις διαθέσιμες βαθμίδες στη φόρμα
            'pricingTiers' => PricingTier::orderBy('discount_percentage')->get(), 
        ]);
    }

    /**
     * Store a newly created user in storage.
     */
    public function store(Request $request)
    {
        // 1. Validation 
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->where('shop_id', Shop::currentId())],
            'password' => ['required','confirmed', PasswordRules::defaults()],
            'role' => ['required', Rule::in(auth()->user()->assignableRoles())],

            // Επικύρωση για το Pricing Tier
            'pricing_tier_id' => ['nullable', Rule::exists('pricing_tiers', 'id')->where('shop_id', Shop::currentId())],

            // Contact & Address
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100', 
            'postal_code' => 'nullable|string|max:20',

            // New Billing Fields
            'company_name' => 'nullable|string|max:255',
            'profession'   => 'nullable|string|max:255',
            'vat_number'   => 'nullable|string|max:50',
            'tax_office'   => 'nullable|string|max:50',
        ]);

        // 2. Create User with Random Password
        $user = User::create([
            'name' => $validatedData['name'],
            'email' => $validatedData['email'],
            'password' => Hash::make($validatedData['password']),
            'role' => $validatedData['role'],
            'pricing_tier_id' => $validatedData['pricing_tier_id'] ?? null, // Αποθήκευση του tier
            'phone' => $validatedData['phone'],
            'address' => $validatedData['address'],
            'city' => $validatedData['city'],
            'country' => $validatedData['country'],
            'postal_code' => $validatedData['postal_code'],

            // New Billing Fields
            'company_name' => $validatedData['company_name'],
            'profession'   => $validatedData['profession'],
            'vat_number'   => $validatedData['vat_number'],
            'tax_office'   => $validatedData['tax_office'],
        ]);

        // 3. Generate Password Reset Token & URL
        $token = Password::createToken($user);
        $resetUrl = route('password.reset', ['token' => $token, 'email' => $user->email]);

        // 4. Send Email with Link
        try {
            Mail::to($user->email)->send(new WelcomeUser($user, $resetUrl));
        } catch (\Exception $e) {
            Log::error("Failed to send welcome email: " . $e->getMessage());
        }

        return redirect()->route('dashboard.users.index')->with('success', 'User created successfully.');
    }

    /**
     * Show the form for editing the specified user.
     */
    public function edit(User $user)
    {
        $this->ensureCanManage($user);

        return Inertia::render('dashboard/users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'pricing_tier_id' => $user->pricing_tier_id, // Πέρασμα του tier για να δεθεί στη φόρμα
                'phone' => $user->phone,
                'address' => $user->address,
                'city' => $user->city,
                'country' => $user->country,
                'postal_code' => $user->postal_code,

                // Pass New Billing Fields to Frontend
                'company_name' => $user->company_name,
                'profession'   => $user->profession,
                'vat_number'   => $user->vat_number,
                'tax_office'   => $user->tax_office, 

                'created_at' => $user->created_at->format('Y-m-d H:i:s'),
                'updated_at' => $user->updated_at->format('Y-m-d H:i:s'),
            ],
            'userRoles' => auth()->user()->assignableRoles(),
            'pricingTiers' => PricingTier::orderBy('discount_percentage')->get(), // Στέλνουμε τις βαθμίδες
        ]);
    }

    /**
     * Update the specified user in storage.
     */
    public function update(Request $request, User $user)
    {
        $this->ensureCanManage($user);

        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->where('shop_id', Shop::currentId())->ignore($user->id)],
            'password' => ['nullable', 'confirmed', PasswordRules::defaults()],
            'role' => ['required', Rule::in(auth()->user()->assignableRoles())],

            // Επικύρωση για το Pricing Tier
            'pricing_tier_id' => ['nullable', Rule::exists('pricing_tiers', 'id')->where('shop_id', Shop::currentId())],

            // Contact & Address
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:255',
            'city' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'postal_code' => 'nullable|string|max:20',

            // New Billing Fields
            'company_name' => 'nullable|string|max:255',
            'profession'   => 'nullable|string|max:255',
            'vat_number'   => 'nullable|string|max:50',
            'tax_office'   => 'nullable|string|max:50',
        ]);

        if ($error = $this->lastAdminError($user, $validatedData['role'])) {
            return redirect()->back()->withErrors(['role' => $error]);
        }

        $user->name = $validatedData['name'];
        $user->email = $validatedData['email'];
        $user->role = $validatedData['role'];
        $user->pricing_tier_id = $validatedData['pricing_tier_id'] ?? null; // Ενημέρωση του tier
        $user->phone = $validatedData['phone'];
        $user->address = $validatedData['address'];
        $user->city = $validatedData['city'];
        $user->country = $validatedData['country'];
        $user->postal_code = $validatedData['postal_code'];

        // Update New Fields
        $user->company_name = $validatedData['company_name'];
        $user->profession = $validatedData['profession'];
        $user->vat_number = $validatedData['vat_number'];
        $user->tax_office = $validatedData['tax_office'];

        if (!empty($validatedData['password'])) {
            $user->password = Hash::make($validatedData['password']);
        }

        $user->save();

        return redirect()->route('dashboard.users.index')->with('success', 'User updated successfully.');
    }

    /**
     * Remove the specified user from storage.
     */
    public function destroy(User $user)
    {
        $this->ensureCanManage($user);

        if ($user->id === auth()->id()) {
            return redirect()->route('dashboard.users.index')->with('error', 'You cannot delete your own account.');
        }

        if ($error = $this->lastAdminError($user, null)) {
            return redirect()->route('dashboard.users.index')->with('error', $error);
        }

        $user->delete();
        return redirect()->route('dashboard.users.index')->with('success', 'User deleted successfully.');
    }

    /** Only a platform admin may edit or delete a platform admin. */
    private function ensureCanManage(User $user): void
    {
        abort_if(
            $user->role === User::ROLE_PLATFORM_ADMIN && ! auth()->user()->isPlatformAdmin(),
            403,
            'Only a platform administrator can change this account.'
        );
    }

    /**
     * Why $user may not become $newRole (null = deleted): a shop must keep an admin,
     * and the platform must keep a platform admin. Null when the change is fine.
     */
    private function lastAdminError(User $user, ?string $newRole): ?string
    {
        if ($user->isAdmin() && ! in_array($newRole, User::ADMIN_ROLES, true)
            && User::whereIn('role', User::ADMIN_ROLES)->count() <= 1) {
            return 'This is the only admin of the shop.';
        }

        if ($user->role === User::ROLE_PLATFORM_ADMIN && $newRole !== User::ROLE_PLATFORM_ADMIN
            && User::where('role', User::ROLE_PLATFORM_ADMIN)->count() <= 1) {
            return 'This is the only platform admin.';
        }

        return null;
    }
}