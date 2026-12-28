<?php

namespace App\Http\Controllers\Users;

use App\Events\CheckoutableCheckedIn;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\LicenseSeat;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserBulkCheckoutController extends Controller
{
    /**
     * Show the Manage Assets page for a user.
     * Two tabs: Checkout (available assets) + Check In (assets assigned to user).
     */
    public function create(User $user): View|RedirectResponse
    {
        $this->authorize('checkout', Asset::class);

        $deployableStatusIds = array_keys(Helper::deployableStatusLabelList());

        // Assets available to check out (deployable, not deleted, not assigned)
        $availableAssets = Asset::whereIn('status_id', $deployableStatusIds)
            ->whereNull('deleted_at')
            ->whereNull('assigned_to')
            ->with(['model', 'model.category', 'location'])
            ->orderBy('asset_tag')
            ->get();

        // Assets currently assigned to this user
        $assignedAssets = Asset::whereNull('deleted_at')
            ->where('assigned_to', $user->id)
            ->where('assigned_type', User::class)
            ->with(['model', 'model.category', 'location'])
            ->orderBy('asset_tag')
            ->get();

        return view('users.checkout-assets', compact(
            'user',
            'availableAssets',
            'assignedAssets'
        ));
    }

    /**
     * Bulk checkout: assign selected available assets to the user.
     */
    public function store(Request $request, User $user): RedirectResponse
    {
        $this->authorize('checkout', Asset::class);

        $request->validate([
            'asset_ids'   => 'required|array|min:1',
            'asset_ids.*' => 'integer|exists:assets,id',
            'note'        => 'nullable|string|max:500',
            'checkout_at' => 'nullable|date',
        ]);

        $admin      = Auth::user();
        $checkoutAt = $request->filled('checkout_at')
            ? $request->input('checkout_at')
            : now()->format('Y-m-d H:i:s');
        $note       = $request->input('note', '');

        $successCount = 0;
        $failedTags   = [];

        foreach ($request->input('asset_ids') as $assetId) {
            DB::transaction(function () use ($assetId, $user, $admin, $checkoutAt, $note, &$successCount, &$failedTags) {
                $asset = Asset::whereKey($assetId)->lockForUpdate()->first();

                if (! $asset || ! $asset->availableForCheckout()) {
                    $failedTags[] = $asset ? $asset->asset_tag : "#$assetId";
                    return;
                }

                if ($asset->checkOut($user, $admin, $checkoutAt, '', $note)) {
                    $successCount++;
                } else {
                    $failedTags[] = $asset->asset_tag;
                }
            });
        }

        $userName = $user->getFullNameAttribute();

        if ($successCount > 0 && empty($failedTags)) {
            return redirect()->route('users.checkout-assets.create', $user->id)
                ->with('success', "{$successCount} asset(s) successfully checked out to {$userName}.");
        }

        if ($successCount > 0) {
            return redirect()->route('users.checkout-assets.create', $user->id)
                ->with('warning', "{$successCount} asset(s) checked out to {$userName}. Could not check out: " . implode(', ', $failedTags));
        }

        return redirect()->route('users.checkout-assets.create', $user->id)
            ->with('error', 'No assets were checked out. Failed: ' . implode(', ', $failedTags));
    }

    /**
     * Bulk check-in: unassign selected assets from the user.
     * Mirrors the logic in AssetCheckinController::store().
     */
    public function checkin(Request $request, User $user): RedirectResponse
    {
        $this->authorize('checkin', Asset::class);

        $request->validate([
            'checkin_asset_ids'   => 'required|array|min:1',
            'checkin_asset_ids.*' => 'integer|exists:assets,id',
            'checkin_note'        => 'nullable|string|max:500',
        ]);

        $admin        = Auth::user();
        $note         = $request->input('checkin_note', '');
        $successCount = 0;
        $failedTags   = [];

        // Get the first deployable status to restore the asset to
        $deployableStatusIds = array_keys(Helper::deployableStatusLabelList());
        $defaultStatusId     = (int) collect($deployableStatusIds)->first();

        foreach ($request->input('checkin_asset_ids') as $assetId) {
            $asset = Asset::find($assetId);

            if (! $asset) {
                $failedTags[] = "#$assetId";
                continue;
            }

            // Only check in assets actually assigned to this user
            if ($asset->assigned_to != $user->id || $asset->assigned_type !== User::class) {
                $failedTags[] = $asset->asset_tag;
                continue;
            }

            // Capture original values before mutating (for audit log)
            $originalValues = $asset->getRawOriginal();
            $checkin_at     = now()->format('Y-m-d H:i:s');
            $originalValues['action_date'] = $checkin_at;

            // Disassociate from user — mirrors AssetCheckinController
            $asset->expected_checkin = null;
            $asset->assignedTo()->disassociate($asset);
            $asset->accepted     = null;
            $asset->status_id    = $defaultStatusId;
            $asset->location_id  = $asset->rtd_location_id;
            $asset->last_checkin = $checkin_at;

            // Clear any license seat assignments
            $asset->licenseseats->each(function (LicenseSeat $seat) {
                $seat->update(['assigned_to' => null]);
            });

            // Delete pending checkout acceptances
            CheckoutAcceptance::pending()
                ->whereHasMorph('checkoutable', [Asset::class], function (Builder $query) use ($asset) {
                    $query->where('id', $asset->id);
                })
                ->get()
                ->each(fn ($acceptance) => $acceptance->delete());

            if ($asset->save()) {
                event(new CheckoutableCheckedIn($asset, $user, $admin, $note, $checkin_at, $originalValues));
                $successCount++;
            } else {
                $failedTags[] = $asset->asset_tag;
            }
        }

        $userName = $user->getFullNameAttribute();

        if ($successCount > 0 && empty($failedTags)) {
            return redirect()->route('users.checkout-assets.create', $user->id)
                ->with('success', "{$successCount} asset(s) successfully checked in from {$userName}.");
        }

        if ($successCount > 0) {
            return redirect()->route('users.checkout-assets.create', $user->id)
                ->with('warning', "{$successCount} asset(s) checked in. Could not check in: " . implode(', ', $failedTags));
        }

        return redirect()->route('users.checkout-assets.create', $user->id)
            ->with('error', 'No assets were checked in. Failed: ' . implode(', ', $failedTags));
    }
}
