<?php

namespace App\Http\Controllers;

use App\Models\QrCode;

class QrPrintController extends Controller
{
    public function print($prefix)
    {
        $query = QrCode::where('prefix', $prefix);

        if (request()->has('start') && request()->has('end')) {
            $start = (int) request('start');
            $end = (int) request('end');
            if ($start < 1 || $end < $start || ($end - $start) > 500) {
                abort(400, 'Invalid QR sequence range (max 500).');
            }
            $query->whereBetween('sequence', [$start, $end]);
        }

        $user = auth()->user();
        if ($user->hasRole('Admin')) {
            if (request()->has('lab_id')) {
                $query->where('lab_id', (int) request('lab_id'));
            }
        } elseif ($user->hasRole(['Lab Manager', 'Lab Technician'])) {
            if (!$user->lab_id) {
                abort(403);
            }
            $query->where('lab_id', $user->lab_id);
        } else {
            $query->where('created_by', $user->id);
        }

        $codes = $query->orderBy('sequence')->limit(500)->get();

        if ($codes->isEmpty()) {
            abort(404, 'No QR codes found for this prefix.');
        }

        $labName = $codes->first()->lab?->name
            ?? $user?->lab?->name
            ?? $user?->name
            ?? 'Soil Lab';

        return view('admin.qr-codes-print', compact('codes', 'labName'));
    }

    public function printSelected()
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) request('ids'))))));
        if (empty($ids)) {
            abort(404, 'No QR codes specified.');
        }
        if (count($ids) > 200) {
            abort(400, 'Too many QR codes selected (maximum 200).');
        }

        $query = QrCode::whereIn('id', $ids);
        $user = auth()->user();
        if ($user->hasRole('Admin')) {
            if (request()->has('lab_id')) {
                $query->where('lab_id', (int) request('lab_id'));
            }
        } elseif ($user->hasRole(['Lab Manager', 'Lab Technician'])) {
            if (!$user->lab_id) {
                abort(403);
            }
            $query->where('lab_id', $user->lab_id);
        } else {
            $query->where('created_by', $user->id);
        }

        $codes = $query->orderBy('prefix')->orderBy('sequence')->get();

        if ($codes->isEmpty()) {
            abort(404, 'No QR codes found.');
        }

        $labName = $codes->first()->lab?->name
            ?? $user?->lab?->name
            ?? $user?->name
            ?? 'Soil Lab';

        return view('admin.qr-codes-print', compact('codes', 'labName'));
    }
}
