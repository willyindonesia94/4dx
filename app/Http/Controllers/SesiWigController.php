<?php
namespace App\Http\Controllers;

use App\Models\MasterUnit;
use App\Models\MasterWig;
use App\Models\SesiWig;
use App\Models\MasterLm;
use App\Models\BreakdownLm;
use App\Models\BreakdownWig;
use App\Models\SesiWigKomitmen;
use App\Models\MasterPeriode;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class SesiWigController extends Controller
{
    public function index()
    {
        $userRole = auth()->user()->role_name ?? (auth()->user()->roles->pluck('name')->first() ?? '');
        $isSrmPerencanaan = str_contains(strtoupper($userRole), 'SRM PERENCANAAN');
        
        if ($isSrmPerencanaan) {
            // Find current month and year
            $currentMonth = date('n');
            $currentYear = date('Y');
            
            // Find the closest session in the current month (or just the latest one)
            $currentSesi = SesiWig::where('tahun', $currentYear)
                                  ->where('bulan', $currentMonth)
                                  ->where('tanggal_pelaksanaan', '>=', now()->subDays(3))
                                  ->orderBy('tanggal_pelaksanaan', 'asc')
                                  ->first();
                                  
            if (!$currentSesi) {
                // Fallback to the latest available session
                $currentSesi = SesiWig::orderBy('tanggal_pelaksanaan', 'desc')->first();
            }
            
            if ($currentSesi) {
                return redirect()->route('sesi-wigs.show', $currentSesi->id);
            }
        }

        $sesis = SesiWig::orderBy('tanggal_pelaksanaan', 'desc')->get();
        return view('sesi-wigs.index', compact('sesis'));
    }

    public function generate(Request $request)
    {
        $request->validate([
            'tahun' => 'required|integer',
            'bulan' => 'required|integer|min:1|max:12',
            'level_terlibat' => 'required|array',
        ]);

        $tahun = $request->tahun;
        $bulan = $request->bulan;
        $levels = $request->level_terlibat;
        
        $master = \App\Models\MasterPeriode::where('tahun', $tahun)->where('bulan', $bulan)->first();
        if (!$master) {
            return redirect()->back()->with('error', 'Tidak dapat men-generate Sesi WIG. Master Periode untuk bulan tersebut belum dikonfigurasi.');
        }

        $weeklyCalendars = [];
        if ($master->end_m1) $weeklyCalendars[1] = $master->end_m1;
        if ($master->end_m2) $weeklyCalendars[2] = $master->end_m2;
        if ($master->end_m3) $weeklyCalendars[3] = $master->end_m3;
        if ($master->end_m4) $weeklyCalendars[4] = $master->end_m4;
        if ($master->end_m5) $weeklyCalendars[5] = $master->end_m5;

        // Create Mingguan sessions
        $createdCount = 0;
        foreach ($weeklyCalendars as $w => $endDate) {
            // Tgl Pelaksanaan = 1 hari setelah periode berakhir
            $execDate = \Carbon\Carbon::parse($endDate)->addDay();
            
            $exists = SesiWig::where('tahun', $tahun)->where('bulan', $bulan)->where('minggu_ke', $w)->first();
            if (!$exists) {
                SesiWig::create([
                    'nama_sesi' => "Sesi WIG Mingguan $w - " . strtoupper(\Carbon\Carbon::create($tahun, $bulan, 1)->locale('id')->translatedFormat('F Y')),
                    'tahun' => $tahun,
                    'bulan' => $bulan,
                    'minggu_ke' => $w,
                    'tipe_sesi' => 'Mingguan',
                    'tanggal_pelaksanaan' => $execDate->format('Y-m-d'),
                    'level_terlibat' => $levels,
                ]);
                $createdCount++;
            }
        }

        if ($createdCount > 0) {
            return redirect()->route('sesi-wigs.index')->with('success', "$createdCount Sesi WIG Mingguan baru berhasil digenerate berdasarkan Master Periode.");
        } else {
            return redirect()->route('sesi-wigs.index')->with('info', "Semua Sesi WIG untuk bulan ini sudah ada. Tidak ada sesi baru yang ditambahkan.");
        }
    }

    public function destroy(SesiWig $sesi_wig)
    {
        $sesi_wig->delete();
        return redirect()->route('sesi-wigs.index')->with('success', 'Sesi WIG berhasil dihapus.');
    }

    public function updateNotes(Request $request, SesiWig $sesi_wig)
    {
        $request->validate([
            'komitmen' => 'nullable|string',
            'evaluasi' => 'nullable|string',
        ]);

        $sesi_wig->update($request->only('komitmen', 'evaluasi'));
        return redirect()->back()->with('success', 'Catatan Komitmen dan Evaluasi berhasil disimpan.');
    }

    public function show(Request $request, SesiWig $sesi_wig)
    {
        $endDate = Carbon::parse($sesi_wig->tanggal_pelaksanaan)->endOfDay();
        
        $wig_bulan = $request->get('wig_bulan');
        $lm_unit = $request->get('lm_unit');

        $user = auth()->user();
        $userMatrixGroup = $user ? trim((string)($user->matrix_group_id ?? 'ALL')) : 'ALL';
        $isSuperAdmin = $user && in_array($user->role_name, ['Super Admin', 'superadmin', 'Perencanaan UID']);
        $canEditSesiWig = $isSuperAdmin;
        $isUlpLevel = $user && (($user->unit && strtoupper(trim((string)$user->unit->type)) === 'ULP') || str_contains(strtoupper($user->role_name ?? ''), 'ULP'));
        $isUp3Level = $user && (($user->unit && in_array(strtoupper(trim((string)$user->unit->type)), ['UP3', 'UP2D', 'UP2K'])) || str_contains(strtoupper($user->role_name ?? ''), 'UP3') || str_contains(strtoupper($user->role_name ?? ''), 'UP2D') || str_contains(strtoupper($user->role_name ?? ''), 'UP2K'));

        // Filter WIG & LM sesuai Matrix Bidang User
        $wigsQuery = MasterWig::query();
        if (!$isSuperAdmin && $userMatrixGroup !== '' && strtoupper($userMatrixGroup) !== 'ALL') {
            $allowedDivisis = \App\Models\MasterBidang::getRelatedDivisions($userMatrixGroup);
            $wigsQuery->where(function($q) use ($allowedDivisis) {
                foreach ($allowedDivisis as $div) {
                    $q->orWhereJsonContains('divisi', $div);
                }
            });
        }
        $wigs = $wigsQuery->with(['masterLms' => fn($q) => $q->activeInMonth((int)$sesi_wig->bulan)])->get();

        $calcCapaian = function($target, $realisasi, $polaritas) {
            $target = (float)$target;
            $realisasi = (float)$realisasi;
            $pol = strtolower(trim($polaritas ?? 'positif'));
            $isNeg = ($pol === 'negatif' || $pol === '3');

            if (round($target, 2) <= 0) {
                if (round($realisasi, 2) <= 0) {
                    return null;
                }
                return $isNeg ? 0.0 : 100.0;
            }

            if ($isNeg) {
                return ($realisasi == 0) ? 100.0 : round(($target / $realisasi) * 100, 2);
            }
            return round(($realisasi / $target) * 100, 2);
        };

        $calcWigCapaian = function($target, $realisasi, $polaritas, $hasRealisasiRecord = false) use ($calcCapaian) {
            $pol = strtolower(trim($polaritas ?? 'positif'));
            $isNeg = ($pol === 'negatif' || $pol === '3');
            if ($isNeg && round((float)$target, 2) <= 0) {
                if (round((float)$realisasi, 2) <= 0) {
                    return $hasRealisasiRecord ? 100.0 : 0.0;
                }
                return 0.0;
            }
            return $calcCapaian($target, $realisasi, $polaritas);
        };

        $lmsQuery = MasterLm::with('wig', 'satuan')->activeInMonth((int)$sesi_wig->bulan);
        if (!$isSuperAdmin && $userMatrixGroup !== '' && strtoupper($userMatrixGroup) !== 'ALL') {
            $allowedDivisis = \App\Models\MasterBidang::getRelatedDivisions($userMatrixGroup);
            $lmsQuery->whereHas('wig', function($q) use ($allowedDivisis) {
                $q->where(function($query) use ($allowedDivisis) {
                    foreach ($allowedDivisis as $div) {
                        $query->orWhereJsonContains('divisi', $div);
                    }
                });
            });
        }
        $lms = $lmsQuery->get()->sortBy(function($lm) {
            preg_match('/LM-?(\d+)/i', $lm->judul_lm, $m);
            return (int)($m[1] ?? 999);
        });

        $weeklyCalendars = [];
        $monthlyCalendar = null;
        
        $targetStartDate = Carbon::parse($sesi_wig->tanggal_pelaksanaan)->startOfMonth()->format('Y-m-d');
        $targetEndDate = Carbon::parse($sesi_wig->tanggal_pelaksanaan)->endOfMonth()->format('Y-m-d');

        $weeksData = \App\Models\MasterPeriode::getWeekDates($sesi_wig->tahun, $sesi_wig->bulan);
        
        $lastEnd = $weeksData['target_m1']['end'] ?? null;
        if (!empty($weeksData['target_m5']['end'])) $lastEnd = $weeksData['target_m5']['end'];
        elseif (!empty($weeksData['target_m4']['end'])) $lastEnd = $weeksData['target_m4']['end'];
        elseif (!empty($weeksData['target_m3']['end'])) $lastEnd = $weeksData['target_m3']['end'];
        elseif (!empty($weeksData['target_m2']['end'])) $lastEnd = $weeksData['target_m2']['end'];

        if (!empty($weeksData['target_m1']['start']) && $lastEnd) {
            $monthlyCalendar = [
                'start' => $weeksData['target_m1']['start'], 
                'end' => $lastEnd
            ];
        }
        
        for ($i=1; $i<=5; $i++) {
            if (!empty($weeksData["target_m{$i}"])) {
                $weeklyCalendars[$i] = $weeksData["target_m{$i}"];
            }
        }

        if (strtolower(trim($sesi_wig->tipe_sesi)) === 'mingguan') {
            $w = $sesi_wig->minggu_ke ?? 1;
            if (isset($weeklyCalendars[$w])) {
                $targetStartDate = $weeklyCalendars[$w]['start'];
                $targetEndDate = $weeklyCalendars[$w]['end'];
            } else {
                // Fallback to old behavior
                $targetStartDate = Carbon::create($sesi_wig->tahun, $sesi_wig->bulan, 1)->addDays(($w-1)*7)->format('Y-m-d');
                $targetEndDate = Carbon::create($sesi_wig->tahun, $sesi_wig->bulan, 1)->addDays(($w-1)*7 + 6)->format('Y-m-d');
            }
        } else {
            if ($monthlyCalendar) {
                $targetStartDate = $monthlyCalendar['start'];
                $targetEndDate = $monthlyCalendar['end'];
            }
        }

        $nonSummableSatuans = [1, 2, 14];

        $wigUnitData = []; // Store Unit-level data for WIGs
        $up3List = \App\Models\MasterUnit::whereIn('type', ['UP3', 'UP2D'])->orderBy('name')->get();

        $targetBulan = $wig_bulan ? (int)$wig_bulan : $endDate->month;
        $prevBulan = $targetBulan > 1 ? $targetBulan - 1 : 12;
        $prevTahun = $targetBulan > 1 ? $endDate->year : $endDate->year - 1;

        // Calculate WIG Realization
        foreach ($wigs as $wig) {
            $isNonSummable = in_array($wig->satuan_id, $nonSummableSatuans);
            
            $colBln = 'target_' . [1=>'jan',2=>'feb',3=>'mar',4=>'apr',5=>'mei',6=>'jun',7=>'jul',8=>'agu',9=>'sep',10=>'okt',11=>'nov',12=>'des'][$targetBulan];
            $colPrevBln = 'target_' . [1=>'jan',2=>'feb',3=>'mar',4=>'apr',5=>'mei',6=>'jun',7=>'jul',8=>'agu',9=>'sep',10=>'okt',11=>'nov',12=>'des'][$prevBulan];
            
            // UID Target (Current Month)
            $targetQuery = \Illuminate\Support\Facades\DB::table('breakdown_wigs')->where('wig_id', $wig->id);
            $targetQuery->where('tahun', $endDate->year)->where('unit_id', 1);
            $target = $targetQuery->sum($colBln);
            
            // UID Target (Previous Month)
            $prevTargetQuery = \Illuminate\Support\Facades\DB::table('breakdown_wigs')->where('wig_id', $wig->id);
            $prevTargetQuery->where('tahun', $prevTahun)->where('unit_id', 1);
            $prevTarget = $prevTargetQuery->sum($colPrevBln);
            
            // Realisasi UID: Tarik data bulan berjalan
            $realisasiUidDirect = \App\Models\RealisasiWig::where('wig_id', $wig->id)
                ->where('tahun', $endDate->year)
                ->where('bulan', $targetBulan)
                ->where('unit_id', 1)
                ->first();
                
            $realisasiQuery = \App\Models\RealisasiWig::where('wig_id', $wig->id);
            $hasCurRealRecord = (bool)$realisasiUidDirect;
            if ($realisasiUidDirect) {
                $realisasi = $realisasiUidDirect->angka_realisasi;
            } else {
                $realisasiQ = clone $realisasiQuery;
                $realisasiQ->where('tahun', $endDate->year)->where('bulan', $targetBulan)->where('unit_id', '!=', 1);
                $hasCurRealRecord = (clone $realisasiQ)->exists();
                $realisasi = $isNonSummable ? ($realisasiQ->avg('angka_realisasi') ?? 0) : ($realisasiQ->sum('angka_realisasi') ?? 0);
            }

            // Realisasi UID (Previous Month)
            $realisasiUidDirectPrev = \App\Models\RealisasiWig::where('wig_id', $wig->id)
                ->where('tahun', $prevTahun)
                ->where('bulan', $prevBulan)
                ->where('unit_id', 1)
                ->first();
                
            $hasPrevRealRecord = (bool)$realisasiUidDirectPrev;
            if ($realisasiUidDirectPrev) {
                $prevRealisasi = $realisasiUidDirectPrev->angka_realisasi;
            } else {
                $realisasiQPrev = clone $realisasiQuery;
                $realisasiQPrev->where('tahun', $prevTahun)->where('bulan', $prevBulan)->where('unit_id', '!=', 1);
                $hasPrevRealRecord = (clone $realisasiQPrev)->exists();
                $prevRealisasi = $isNonSummable ? ($realisasiQPrev->avg('angka_realisasi') ?? 0) : ($realisasiQPrev->sum('angka_realisasi') ?? 0);
            }
            
            $wig->total_target = $target;
            $wig->total_realisasi = $realisasi;
            $wig->total_target_prev = $prevTarget;
            $wig->total_realisasi_prev = $prevRealisasi;
            
            $wig->capaian = round($calcWigCapaian($target, $realisasi, $wig->polaritas, $hasCurRealRecord) ?? 0, 2);
            $wig->capaian_prev = round($calcWigCapaian($prevTarget, $prevRealisasi, $wig->polaritas, $hasPrevRealRecord) ?? 0, 2);
            
            // --- CALC TREND CAPAIAN WIG PER BULAN ---
            $trend = [];
            for ($m = 1; $m <= $targetBulan; $m++) {
                $colM = 'target_' . [1=>'jan',2=>'feb',3=>'mar',4=>'apr',5=>'mei',6=>'jun',7=>'jul',8=>'agu',9=>'sep',10=>'okt',11=>'nov',12=>'des'][$m];
                $tMQuery = clone $targetQuery;
                $tM = $tMQuery->sum($colM);
                
                $rMDirect = \App\Models\RealisasiWig::where('wig_id', $wig->id)
                    ->where('tahun', $endDate->year)
                    ->where('bulan', $m)
                    ->where('unit_id', 1)
                    ->first();
                    
                $hasMReal = (bool)$rMDirect;
                if ($rMDirect) {
                    $rM = $rMDirect->angka_realisasi;
                } else {
                    $rMQ = clone $realisasiQuery;
                    $rMQ->where('tahun', $endDate->year)->where('bulan', $m)->where('unit_id', '!=', 1);
                    $hasMReal = (clone $rMQ)->exists();
                    $rM = $isNonSummable ? ($rMQ->avg('angka_realisasi') ?? 0) : ($rMQ->sum('angka_realisasi') ?? 0);
                }
                
                $trend[$m] = round($calcWigCapaian($tM, $rM, $wig->polaritas, $hasMReal) ?? 0, 2);
            }
            $wig->trend_capaian = $trend;
            
            // --- UNIT LEVEL (UP3) FOR WIG TABLE ---
            $wigUnitData[$wig->id] = [];
            foreach ($up3List as $up3) {
                // Current Month
                $curT = \Illuminate\Support\Facades\DB::table('breakdown_wigs')
                            ->where('wig_id', $wig->id)->where('tahun', $endDate->year)->where('unit_id', $up3->id)->sum($colBln);
                $curRQuery = \App\Models\RealisasiWig::where('wig_id', $wig->id)
                            ->where('tahun', $endDate->year)->where('bulan', $targetBulan)->where('unit_id', $up3->id);
                $curHasReal = (clone $curRQuery)->exists();
                $curR = $curRQuery->sum('angka_realisasi') ?? 0;
                
                $curPct = $calcWigCapaian($curT, $curR, $wig->polaritas, $curHasReal);
                
                // Previous Month
                $prevT = \Illuminate\Support\Facades\DB::table('breakdown_wigs')
                            ->where('wig_id', $wig->id)->where('tahun', $prevTahun)->where('unit_id', $up3->id)->sum($colPrevBln);
                $prevRQuery = \App\Models\RealisasiWig::where('wig_id', $wig->id)
                            ->where('tahun', $prevTahun)->where('bulan', $prevBulan)->where('unit_id', $up3->id);
                $prevHasReal = (clone $prevRQuery)->exists();
                $prevR = $prevRQuery->sum('angka_realisasi') ?? 0;
                
                $prevPct = $calcWigCapaian($prevT, $prevR, $wig->polaritas, $prevHasReal);
                
                $wigUnitData[$wig->id][$up3->id] = [
                    'cur' => ['t' => $curT, 'r' => $curR, 'pct' => round($curPct ?? 0, 2)],
                    'prev' => ['t' => $prevT, 'r' => $prevR, 'pct' => round($prevPct ?? 0, 2)]
                ];
            }
        }

        // Calculate LM Realization
        foreach ($lms as $lm) {
            $isNonSummable = $lm->isAverage();
            
            $realisasiQuery = \App\Models\Realisasi::where('lm_id', $lm->id)
                ->where('tanggal_input', '>=', $targetStartDate . ' 00:00:00')
                ->where('tanggal_input', '<=', $targetEndDate . ' 23:59:59');
                
            $targetQuery = BreakdownLm::where('lm_id', $lm->id)
                ->where('periode_start', '=', $targetStartDate)
                ->where('periode_end', '=', $targetEndDate);

            if ($lm_unit) {
                $realisasiQuery->where('unit_id', $lm_unit);
                $targetQuery->where('unit_id', $lm_unit);
                
                $realisasi = $realisasiQuery->sum('angka_realisasi') ?? 0;
            } else {
                // UID Level
                $targetQuery->where('unit_id', 1);
                $realisasiQuery->where('unit_id', '!=', 1);
                
                if ($isNonSummable) {
                    $realisasi = $realisasiQuery->avg('angka_realisasi') ?? 0;
                } else {
                    $realisasi = $realisasiQuery->sum('angka_realisasi') ?? 0;
                }
            }

            $target = $targetQuery->sum('angka_target') ?? 0;

            if ($target == 0) {
                if ($lm_unit) {
                    $ulpIds = \App\Models\MasterUnit::where('parent_id', $lm_unit)->pluck('id');
                    if ($ulpIds->count() > 0) {
                        $ulpQuery = \App\Models\BreakdownLm::where('lm_id', $lm->id)
                            ->where('periode_start', '=', $targetStartDate)
                            ->where('periode_end', '=', $targetEndDate)
                            ->whereIn('unit_id', $ulpIds);
                        $target = $isNonSummable ? ($ulpQuery->avg('angka_target') ?? 0) : ($ulpQuery->sum('angka_target') ?? 0);
                    }
                } else {
                    $up3Ids = \App\Models\MasterUnit::whereIn('type', ['UP3', 'UP2D', 'UP2K'])->pluck('id');
                    $up3Query = \App\Models\BreakdownLm::where('lm_id', $lm->id)
                        ->where('periode_start', '=', $targetStartDate)
                        ->where('periode_end', '=', $targetEndDate)
                        ->whereIn('unit_id', $up3Ids);
                    $target = $isNonSummable ? ($up3Query->avg('angka_target') ?? 0) : ($up3Query->sum('angka_target') ?? 0);
                }
            }

            $lm->total_target = $target;
            $lm->total_realisasi = $realisasi;
            
            $capVal = $calcCapaian($target, $realisasi, $lm->polaritas);
            $lm->capaian = $capVal !== null ? round($capVal, 2) : null;
        }
        
        // Filter Unit sesuai tingkatan akses User (ULP/UP3/UID)
        $ulpsQuery = MasterUnit::where('type', 'ULP')->orderBy('name');
        $up3sQuery = MasterUnit::where('type', 'UP3')->orderBy('name');
        $unitsQuery = MasterUnit::whereIn('type', ['UP3', 'UP2D', 'ULP'])->orderBy('type')->orderBy('name');
        $up2dUnit = MasterUnit::where('type', 'UP2D')->orWhere('name', 'like', '%UP2D%')->first();

        $unitType = ($user && $user->unit) ? strtoupper(trim((string)$user->unit->type)) : null;
        if (!$isSuperAdmin && $user && $user->unit) {
            if ($unitType === 'ULP') {
                $ulpsQuery->where('id', $user->unit_id);
                $up3sQuery->where('id', $user->unit->parent_id);
                $unitsQuery->whereIn('id', [$user->unit_id, $user->unit->parent_id]);
            } elseif (in_array($unitType, ['UP3', 'UP2D', 'UP2K'])) {
                if (in_array($unitType, ['UP2D', 'UP2K'])) {
                    $ulpsQuery->whereRaw('1=0');
                    $up3sQuery = MasterUnit::where('id', $user->unit_id);
                    $unitsQuery->where('id', $user->unit_id);
                } else {
                    $ulpsQuery->where('parent_id', $user->unit_id);
                    $up3sQuery->where('id', $user->unit_id);
                    $unitsQuery->whereIn('id', function($q) use ($user) {
                        $q->select('id')->from('master_units')
                          ->where('id', $user->unit_id)
                          ->orWhere('parent_id', $user->unit_id);
                    });
                }
            }
        }
        $allUlps = $ulpsQuery->get();
        $up3s    = $up3sQuery->get();
        $units   = $unitsQuery->get();

        $filteredUp3sByWig = [];
        foreach ($wigs as $wig) {
            $wigLmIds = $wig->masterLms->pluck('id')->toArray();
            $hasUp2dTargets = $up2dUnit && \App\Models\BreakdownLm::whereIn('lm_id', $wigLmIds)->where('unit_id', $up2dUnit->id)->exists();
            $isWig4 = $hasUp2dTargets
                || preg_match('/(wig\s*[-_]?\s*(4|iv)\b|frequency\s*rate|accident|k3|keselamatan|inspekta|ccv|peningkatan\s*kepuasan\s*pelanggan)/i', $wig->judul);

            if ($isSuperAdmin || !in_array($unitType ?? '', ['UP3', 'ULP', 'UP2D', 'UP2K'])) {
                $filtered = ($isWig4 && $up2dUnit && !$up3s->contains('id', $up2dUnit->id)) ? $up3s->concat([$up2dUnit]) : $up3s;
            } else {
                $filtered = collect($up3s)->filter(function($u) use ($isWig4) {
                    $type = strtoupper(trim($u->type ?? ''));
                    if ($type === 'UP2D') return $isWig4;
                    if ($type === 'UP2K') return false;
                    return true;
                });
            }
            $filteredUp3sByWig[$wig->id] = $filtered->sortBy(function($u) {
                $type = strtoupper(trim($u->type ?? ''));
                if ($type === 'UP2D') return 'z_' . strtolower($u->name);
                return 'a_' . strtolower($u->name);
            })->values();
        }

        $leaderboardScores = \Illuminate\Support\Facades\DB::table('realisasis')
            ->where('tanggal_input', '<=', $endDate)
            ->select('unit_id', \Illuminate\Support\Facades\DB::raw('SUM(angka_realisasi) as score'))
            ->groupBy('unit_id')
            ->pluck('score', 'unit_id')->toArray();

        $leaderboard = [];
        foreach ($allUlps as $ulp) {
            $leaderboard[] = ['unit' => $ulp->name, 'score' => $leaderboardScores[$ulp->id] ?? 0];
        }
        usort($leaderboard, fn($a, $b) => $b['score'] <=> $a['score']);
        $leaderboard = array_slice($leaderboard, 0, 10);

        $bdQuery = \Illuminate\Support\Facades\DB::table('breakdown_lms')
            ->where('periode_start', '=', $targetStartDate)
            ->where('periode_end', '=', $targetEndDate)
            ->select('lm_id', 'unit_id', \Illuminate\Support\Facades\DB::raw('SUM(angka_target) as target'))
            ->groupBy('lm_id', 'unit_id')
            ->get();
            


        $previousSesi = SesiWig::where('tanggal_pelaksanaan', '<', $sesi_wig->tanggal_pelaksanaan)
            ->orderBy('tanggal_pelaksanaan', 'desc')
            ->first();

        // Get the chosen presenters
        $presenters = $sesi_wig->presenters;

        // --- Fetch Data for LM Matrix Table ---
        $sesi_wigs_matrix = \App\Models\SesiWig::where('tahun', $sesi_wig->tahun)
            ->where('bulan', $sesi_wig->bulan)
            ->orderByRaw('CASE WHEN minggu_ke IS NULL THEN 1 ELSE 0 END, minggu_ke ASC')
            ->get();

        $matrixTargets = [];
        $matrixRealisasi = [];
        $matrixRealisasiCount = [];
        $matrixKomitmen = [];


        foreach ($sesi_wigs_matrix as $sw) {
            $isMingguan = strtolower(trim($sw->tipe_sesi)) === 'mingguan';
            $w = $sw->minggu_ke ?? 1;

            if ($isMingguan) {
                if (isset($weeklyCalendars[$w])) {
                    $swStart = $weeklyCalendars[$w]['start'];
                    $swEnd = $weeklyCalendars[$w]['end'];
                } else {
                    // Fallback to old behavior if no breakdown LM found
                    $swStart = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->addDays(($w-1)*7)->format('Y-m-d');
                    $swEnd = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->addDays(($w-1)*7 + 6)->format('Y-m-d');
                }
            } else {
                if ($monthlyCalendar) {
                    $swStart = $monthlyCalendar['start'];
                    $swEnd = $monthlyCalendar['end'];
                } else {
                    // Fallback
                    $swStart = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->format('Y-m-d');
                    $swEnd = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->endOfMonth()->format('Y-m-d');
                }
            }
            
            $targets = \Illuminate\Support\Facades\DB::table('breakdown_lms')
                ->where('periode_start', '=', $swStart)
                ->where('periode_end', '=', $swEnd)
                ->orderBy('id', 'asc')
                ->get();
            foreach ($targets as $t) {
                $matrixTargets[$t->lm_id][$t->unit_id][$sw->id] = $t->angka_target;
            }

            if ($isMingguan) {
                $fallbackWeeklyTargets = \Illuminate\Support\Facades\DB::table('breakdown_lms')
                    ->where('bulan', $sw->bulan)
                    ->where('tahun', $sw->tahun)
                    ->whereRaw('DATEDIFF(periode_end, periode_start) < 20')
                    ->orderBy('periode_start', 'asc')
                    ->orderBy('id', 'asc')
                    ->get()
                    ->groupBy(fn($row) => $row->lm_id . '_' . $row->unit_id);

                foreach ($fallbackWeeklyTargets as $key => $rowsGroup) {
                    $firstRow = $rowsGroup->first();
                    if (isset($matrixTargets[$firstRow->lm_id][$firstRow->unit_id][$sw->id])) {
                        continue;
                    }
                    $matched = $rowsGroup->first(function($row) use ($swStart, $swEnd) {
                        return $row->periode_start >= $swStart && $row->periode_start <= $swEnd;
                    });
                    if (!$matched) {
                        $uniquePeriods = $rowsGroup->unique(fn($r) => $r->periode_start . '_' . $r->periode_end)->values();
                        $matched = $uniquePeriods->get($w - 1);
                    }
                    if ($matched && (float)$matched->angka_target > 0) {
                        $matrixTargets[$matched->lm_id][$matched->unit_id][$sw->id] = $matched->angka_target;
                    }
                }
            }

            $realisasis = \Illuminate\Support\Facades\DB::table('realisasis')
                ->where('tanggal_input', '>=', $swStart . ' 00:00:00')
                ->where('tanggal_input', '<=', $swEnd . ' 23:59:59')
                ->get();
            foreach ($realisasis as $r) {
                $matrixRealisasi[$r->lm_id][$r->unit_id][$sw->id] = ($matrixRealisasi[$r->lm_id][$r->unit_id][$sw->id] ?? 0) + $r->angka_realisasi;
                $matrixRealisasiCount[$r->lm_id][$r->unit_id][$sw->id] = ($matrixRealisasiCount[$r->lm_id][$r->unit_id][$sw->id] ?? 0) + 1;
            }

            if (class_exists(\App\Models\SesiWigKomitmen::class)) {
                $komitmens = \App\Models\SesiWigKomitmen::where('sesi_wig_id', $sw->id)->get();
                foreach ($komitmens as $k) {
                    $matrixKomitmen[$k->lm_id][$k->unit_id][$sw->id] = [
                        'komitmen' => $k->komitmen,
                        'carry_over' => $k->carry_over,
                        'has_form' => true
                    ];
                }
            }
        }

        $sesi_wigs_month = $sesi_wigs_matrix;

        $isWig4Fn = function($wigObj) {
            if (!$wigObj) return false;
            $judul = strtolower($wigObj->judul ?? '');
            $div = is_array($wigObj->divisi ?? null) ? implode(' ', $wigObj->divisi) : (string)($wigObj->divisi ?? '');
            return (bool) preg_match('/(wig\s*[-_]?\s*(4|iv)\b|frequency\s*rate|zero\s*accident|accident|k3l?\b|keselamatan)/i', $judul . ' ' . $div);
        };

        // Catat UP3 mana saja yang memiliki target langsung di Cascading LM UP3 sebelum rollup ULP
        $up3HasDirectTargets = [];
        foreach ($lms as $lm) {
            foreach ($up3s as $up3) {
                foreach ($sesi_wigs_matrix as $sw) {
                    if (($matrixTargets[$lm->id][$up3->id][$sw->id] ?? 0) > 0) {
                        $up3HasDirectTargets[$lm->id][$up3->id] = true;
                        break;
                    }
                }
            }
        }

        // --- Aggregation (Rollup) ULP -> UP3 -> UID ---
        foreach ($lms as $lm) {
            $isNonSummable = $lm->isAverage();
            $wigOfLmRollup = $wigs->where('id', $lm->wig_id)->first() ?? ($lm->wig ?? null);
            $isWig4Rollup = $isWig4Fn($wigOfLmRollup);
            foreach ($sesi_wigs_matrix as $sw) {
                // Average daily ULP inputs if non-summable (like percentage %)
                if ($isNonSummable) {
                    foreach ($allUlps as $ulp) {
                        if (isset($matrixRealisasiCount[$lm->id][$ulp->id][$sw->id]) && $matrixRealisasiCount[$lm->id][$ulp->id][$sw->id] > 0) {
                            $matrixRealisasi[$lm->id][$ulp->id][$sw->id] /= $matrixRealisasiCount[$lm->id][$ulp->id][$sw->id];
                        }
                    }
                }
                
                // Rollup ULP to UP3
                foreach ($up3s as $up3) {
                    $ulpsOfUp3 = $allUlps->where('parent_id', $up3->id);
                    if ($ulpsOfUp3->isNotEmpty()) {
                        $sumTarget = 0; $sumReal = 0; $sumKom = 0;
                        $countUlpTarget = 0; $countUlpReal = 0; $countUlpKom = 0;
                        $hasAnyUlpKom = false;
                        
                        foreach ($ulpsOfUp3 as $ulp) {
                            $t = $matrixTargets[$lm->id][$ulp->id][$sw->id] ?? 0;
                            $r = $matrixRealisasi[$lm->id][$ulp->id][$sw->id] ?? 0;
                            $komData = $matrixKomitmen[$lm->id][$ulp->id][$sw->id] ?? null;
                            $k = ($komData && isset($komData['komitmen']) && $komData['komitmen'] !== null && $komData['komitmen'] !== '') ? (float)$komData['komitmen'] : null;
                            
                            if ($t > 0) { $sumTarget += $t; $countUlpTarget++; }
                            if ($r > 0) { $sumReal += $r; $countUlpReal++; }
                            if ($k !== null) {
                                $hasAnyUlpKom = true;
                                $sumKom += $k;
                                if ($k > 0) { $countUlpKom++; }
                            }
                        }
                        
                        $existingUp3HasForm = $matrixKomitmen[$lm->id][$up3->id][$sw->id]['has_form'] ?? false;
                        if ($isNonSummable) {
                            if ($isWig4Rollup || !isset($matrixTargets[$lm->id][$up3->id][$sw->id]) || $matrixTargets[$lm->id][$up3->id][$sw->id] == 0) {
                                $matrixTargets[$lm->id][$up3->id][$sw->id] = $countUlpTarget > 0 ? ($sumTarget / $countUlpTarget) : $sumTarget;
                            }
                            $matrixRealisasi[$lm->id][$up3->id][$sw->id] = $countUlpReal > 0 ? ($sumReal / $countUlpReal) : $sumReal;
                            if ($hasAnyUlpKom) {
                                $matrixKomitmen[$lm->id][$up3->id][$sw->id] = [
                                    'komitmen' => $countUlpKom > 0 ? ($sumKom / $countUlpKom) : 0,
                                    'carry_over' => 0,
                                    'has_form' => $existingUp3HasForm
                                ];
                            }
                        } else {
                            if (!isset($matrixTargets[$lm->id][$up3->id][$sw->id]) || $matrixTargets[$lm->id][$up3->id][$sw->id] == 0) {
                                $matrixTargets[$lm->id][$up3->id][$sw->id] = $sumTarget;
                            }
                            if (!isset($matrixRealisasi[$lm->id][$up3->id][$sw->id]) || $matrixRealisasi[$lm->id][$up3->id][$sw->id] == 0) {
                                $matrixRealisasi[$lm->id][$up3->id][$sw->id] = $sumReal;
                            }
                            if ($hasAnyUlpKom) {
                                $matrixKomitmen[$lm->id][$up3->id][$sw->id] = [
                                    'komitmen' => round($sumKom, 2),
                                    'carry_over' => 0,
                                    'has_form' => $existingUp3HasForm
                                ];
                            }
                        }
                    }
                }
                
                // Rollup UP3 to UID
                $sumTargetUid = 0; $sumRealUid = 0; $sumKomUid = 0;
                $countUp3Target = 0; $countUp3Real = 0; $countUp3Kom = 0;
                $hasAnyUp3Kom = false;
                $wigOfLm = $wigs->where('id', $lm->wig_id)->first();
                $hasUp2dTargets = $up2dUnit && \App\Models\BreakdownLm::where('lm_id', $lm->id)->where('unit_id', $up2dUnit->id)->exists();
                $isWig4 = $hasUp2dTargets
                    || ($wigOfLm && preg_match('/(wig\s*[-_]?\s*(4|iv)\b|frequency\s*rate|accident|k3|keselamatan|inspekta|ccv|peningkatan\s*kepuasan\s*pelanggan)/i', $wigOfLm->judul));
                $rollupUp3s = ($isWig4 && $up2dUnit && !$up3s->contains('id', $up2dUnit->id)) ? $up3s->concat([$up2dUnit]) : $up3s;
                foreach ($rollupUp3s as $up3) {
                    $t = $matrixTargets[$lm->id][$up3->id][$sw->id] ?? 0;
                    $r = $matrixRealisasi[$lm->id][$up3->id][$sw->id] ?? 0;
                    $komData = $matrixKomitmen[$lm->id][$up3->id][$sw->id] ?? null;
                    $k = ($komData && isset($komData['komitmen']) && $komData['komitmen'] !== null && $komData['komitmen'] !== '') ? (float)$komData['komitmen'] : null;
                    
                    if ($t > 0) { $sumTargetUid += $t; $countUp3Target++; }
                    if ($r > 0) { $sumRealUid += $r; $countUp3Real++; }
                    if ($k !== null) {
                        $hasAnyUp3Kom = true;
                        $sumKomUid += $k;
                        if ($k > 0) { $countUp3Kom++; }
                    }
                }
                
                if ($isNonSummable) {
                    $matrixTargets[$lm->id][1][$sw->id] = $countUp3Target > 0 ? ($sumTargetUid / $countUp3Target) : $sumTargetUid;
                    $matrixRealisasi[$lm->id][1][$sw->id] = $countUp3Real > 0 ? ($sumRealUid / $countUp3Real) : $sumRealUid;
                    if ($hasAnyUp3Kom) {
                        $matrixKomitmen[$lm->id][1][$sw->id] = [
                            'komitmen' => $countUp3Kom > 0 ? ($sumKomUid / $countUp3Kom) : 0,
                            'carry_over' => 0,
                            'has_form' => false
                        ];
                    }
                } else {
                    if (!isset($matrixTargets[$lm->id][1][$sw->id]) || $matrixTargets[$lm->id][1][$sw->id] == 0) {
                        $matrixTargets[$lm->id][1][$sw->id] = $sumTargetUid;
                    }
                    if (!isset($matrixRealisasi[$lm->id][1][$sw->id]) || $matrixRealisasi[$lm->id][1][$sw->id] == 0) {
                        $matrixRealisasi[$lm->id][1][$sw->id] = $sumRealUid;
                    }
                    if ($hasAnyUp3Kom) {
                        $matrixKomitmen[$lm->id][1][$sw->id] = [
                            'komitmen' => round($sumKomUid, 2),
                            'carry_over' => 0,
                            'has_form' => false
                        ];
                    }
                }
            }
        }

        // --- Calculate Target Bulanan & Defisit Bulan Lalu ---
        $matrixTargetBulanan = [];
        $matrixDefisitBulanLalu = [];

        // 1. Cek record bulanan (durasi >= 20 hari) untuk bulan berjalan berdasarkan MasterPeriode
        $curMonthPeriod = MasterPeriode::getMonthlyPeriod($sesi_wig->tahun, $sesi_wig->bulan);
        $startCurMonth = $curMonthPeriod['start'];
        $endCurMonth = $curMonthPeriod['end'];
        $curMonthlyBdRecords = DB::table('breakdown_lms')
            ->where(function($q) use ($sesi_wig, $startCurMonth, $endCurMonth) {
                $q->where(function($sq) use ($sesi_wig) {
                    $sq->where('bulan', $sesi_wig->bulan)
                       ->where('tahun', $sesi_wig->tahun);
                })->orWhere(function($sq) use ($startCurMonth, $endCurMonth) {
                    $sq->whereNull('bulan')
                       ->where('periode_start', '>=', $startCurMonth)
                       ->where('periode_start', '<=', $endCurMonth);
                });
            })
            ->orderBy('id', 'desc')
            ->get();
        $curMonthlyBdMap = [];
        foreach ($curMonthlyBdRecords as $b) {
            $diff = Carbon::parse($b->periode_start)->diffInDays(Carbon::parse($b->periode_end));
            if ($diff >= 20) {
                if (!isset($curMonthlyBdMap[$b->lm_id][$b->unit_id])) {
                    $curMonthlyBdMap[$b->lm_id][$b->unit_id] = (float)$b->angka_target;
                }
            }
        }

        // 2. Data Bulan Lalu untuk Defisit Bulan Lalu berdasarkan MasterPeriode operasional
        $prevBulanNum = $sesi_wig->bulan > 1 ? $sesi_wig->bulan - 1 : 12;
        $prevTahunNum = $sesi_wig->bulan > 1 ? $sesi_wig->tahun : $sesi_wig->tahun - 1;
        $prevMonthPeriod = MasterPeriode::getMonthlyPeriod($prevTahunNum, $prevBulanNum);
        $startPrev = $prevMonthPeriod['start'];
        $endPrev = $prevMonthPeriod['end'];

        $prevBdRecords = DB::table('breakdown_lms')
            ->where(function($q) use ($prevBulanNum, $prevTahunNum, $startPrev, $endPrev) {
                $q->where(function($sq) use ($prevBulanNum, $prevTahunNum) {
                    $sq->where('bulan', $prevBulanNum)
                       ->where('tahun', $prevTahunNum);
                })->orWhere(function($sq) use ($startPrev, $endPrev) {
                    $sq->whereNull('bulan')
                       ->where('periode_start', '>=', $startPrev)
                       ->where('periode_start', '<=', $endPrev);
                });
            })
            ->orderBy('id', 'desc')
            ->get();
        $prevRealRecords = DB::table('realisasis')
            ->where('tanggal_input', '>=', $startPrev . ' 00:00:00')
            ->where('tanggal_input', '<=', $endPrev . ' 23:59:59')
            ->select('lm_id', 'unit_id', DB::raw('SUM(angka_realisasi) as total_realisasi'), DB::raw('AVG(angka_realisasi) as avg_realisasi'))
            ->groupBy('lm_id', 'unit_id')
            ->get();

        $prevRealMap = [];
        foreach ($prevRealRecords as $pr) {
            $prevRealMap[$pr->lm_id][$pr->unit_id] = [
                'sum' => (float)$pr->total_realisasi,
                'avg' => (float)$pr->avg_realisasi,
            ];
        }

        $prevBdMap = [];
        foreach ($prevBdRecords as $b) {
            $diff = Carbon::parse($b->periode_start)->diffInDays(Carbon::parse($b->periode_end));
            if ($diff >= 20) {
                if (!isset($prevBdMap[$b->lm_id][$b->unit_id]['monthly']) && (float)$b->angka_target > 0) {
                    $prevBdMap[$b->lm_id][$b->unit_id]['monthly'] = (float)$b->angka_target;
                }
            } else {
                $prevBdMap[$b->lm_id][$b->unit_id]['weekly'][] = (float)$b->angka_target;
            }
        }

        foreach ($lms as $lm) {
            $isPercent = (($lm->satuan_id ?? null) == 1) || (trim($lm->satuan->name ?? '') === '%');
            $isPolaritasNegatif = strtolower(trim($lm->polaritas ?? 'positif')) === 'negatif' || ($lm->polaritas === '3');
            $wigOfLmCo = $wigs->where('id', $lm->wig_id)->first() ?? ($lm->wig ?? null);
            $isWig4Co = $isWig4Fn($wigOfLmCo);
            $wigJudulCo = strtolower($wigOfLmCo->judul ?? '');
            $wigIdCo = (int)($wigOfLmCo->id ?? $lm->wig_id ?? 0);
            $isWig1Co = ($wigIdCo === 1) || (bool)preg_match('/(wig\s*[-_]?\s*(1|i)\b|penjualan)/i', $wigJudulCo);
            preg_match('/LM-?\s*(\d+)/i', $lm->judul_lm ?? '', $mCo);
            $lmNumCo = isset($mCo[1]) ? (int)$mCo[1] : 0;
            $isRoundUpCo = $isWig1Co && ($lmNumCo === 3);
            $isEligibleCarryOver = !$isPercent && !$isPolaritasNegatif && !$isWig4Co;
            $isNonSummable = $lm->isAverage();

            // A. Target Bulanan Bulan Berjalan & Defisit Bulan Lalu untuk ULP
            $prevTargetUlp = [];
            $prevRealUlp = [];
            foreach ($allUlps as $ulp) {
                // Target Bulanan Bulan Ini
                if (isset($curMonthlyBdMap[$lm->id][$ulp->id]) && $curMonthlyBdMap[$lm->id][$ulp->id] > 0) {
                    $matrixTargetBulanan[$lm->id][$ulp->id] = $curMonthlyBdMap[$lm->id][$ulp->id];
                } else {
                    $sumT = 0; $cntT = 0;
                    foreach ($sesi_wigs_matrix as $sw) {
                        $tVal = $matrixTargets[$lm->id][$ulp->id][$sw->id] ?? 0;
                        if ($tVal > 0) { $sumT += $tVal; $cntT++; }
                    }
                    $matrixTargetBulanan[$lm->id][$ulp->id] = $isNonSummable ? ($cntT > 0 ? $sumT / $cntT : 0) : $sumT;
                }

                // Defisit Bulan Lalu
                $ulpPrevBd = $prevBdMap[$lm->id][$ulp->id] ?? null;
                $tPrev = 0;
                if ($ulpPrevBd) {
                    if (isset($ulpPrevBd['monthly'])) {
                        $tPrev = $ulpPrevBd['monthly'];
                    } elseif (!empty($ulpPrevBd['weekly'])) {
                        $tPrev = $isNonSummable 
                            ? (count($ulpPrevBd['weekly']) > 0 ? array_sum($ulpPrevBd['weekly']) / count($ulpPrevBd['weekly']) : 0)
                            : array_sum($ulpPrevBd['weekly']);
                    }
                }
                $rPrev = $isNonSummable ? ($prevRealMap[$lm->id][$ulp->id]['avg'] ?? 0) : ($prevRealMap[$lm->id][$ulp->id]['sum'] ?? 0);
                $prevTargetUlp[$ulp->id] = $tPrev;
                $prevRealUlp[$ulp->id] = $rPrev;
                $defUlpVal = ($isEligibleCarryOver && ($matrixTargetBulanan[$lm->id][$ulp->id] ?? 0) > 0) ? max(0, round($tPrev - $rPrev, 2)) : 0;
                $matrixDefisitBulanLalu[$lm->id][$ulp->id] = $isRoundUpCo ? (int)ceil($defUlpVal) : $defUlpVal;
            }

            // B. Target Bulanan Bulan Berjalan & Defisit Bulan Lalu untuk UP3
            foreach ($up3s as $up3) {
                $ulpsOfUp3 = $allUlps->where('parent_id', $up3->id);
                $sumTCur = 0; $cntTCur = 0;
                $sumDefUlp = 0;
                $sumRPrevUlp = 0; $cntRPrevUlp = 0;
                if ($ulpsOfUp3->isNotEmpty()) {
                    foreach ($ulpsOfUp3 as $u) {
                        $tCur = $matrixTargetBulanan[$lm->id][$u->id] ?? 0;
                        if ($tCur > 0) { $sumTCur += $tCur; $cntTCur++; }
                        $sumDefUlp += $matrixDefisitBulanLalu[$lm->id][$u->id] ?? 0;
                        $rPU = $prevRealUlp[$u->id] ?? 0;
                        if ($rPU > 0) { $sumRPrevUlp += $rPU; $cntRPrevUlp++; }
                    }
                }

                $hasDirectUp3CurMonthly = isset($curMonthlyBdMap[$lm->id][$up3->id]) && $curMonthlyBdMap[$lm->id][$up3->id] > 0;
                $hasDirectUp3CurWeekly = !empty($up3HasDirectTargets[$lm->id][$up3->id]);

                // WIG 1, 2, 3: prioritaskan Cascading LM UP3 jika tersedia; WIG 4: gunakan rollup ULP jika tersedia
                $useUp3Direct = (!$isWig4Co && ($hasDirectUp3CurMonthly || $hasDirectUp3CurWeekly))
                    || ($ulpsOfUp3->isEmpty())
                    || ($sumTCur <= 0);

                if (!$useUp3Direct) {
                    $matrixTargetBulanan[$lm->id][$up3->id] = $isNonSummable ? ($cntTCur > 0 ? $sumTCur / $cntTCur : 0) : round($sumTCur, 2);
                    $defUp3Val = ($isEligibleCarryOver && ($matrixTargetBulanan[$lm->id][$up3->id] ?? 0) > 0) ? ($isNonSummable ? ($cntTCur > 0 ? $sumDefUlp / $cntTCur : 0) : round($sumDefUlp, 2)) : 0;
                    $matrixDefisitBulanLalu[$lm->id][$up3->id] = $isRoundUpCo ? (int)ceil($defUp3Val) : $defUp3Val;
                } else {
                    if ($hasDirectUp3CurMonthly) {
                        $matrixTargetBulanan[$lm->id][$up3->id] = $curMonthlyBdMap[$lm->id][$up3->id];
                    } else {
                        $sumT = 0; $cntT = 0;
                        foreach ($sesi_wigs_matrix as $sw) {
                            $tVal = $matrixTargets[$lm->id][$up3->id][$sw->id] ?? 0;
                            if ($tVal > 0) { $sumT += $tVal; $cntT++; }
                        }
                        $matrixTargetBulanan[$lm->id][$up3->id] = $isNonSummable ? ($cntT > 0 ? $sumT / $cntT : 0) : $sumT;
                    }
                    $up3PrevBd = $prevBdMap[$lm->id][$up3->id] ?? null;
                    $tPrev = 0;
                    if ($up3PrevBd) {
                        if (isset($up3PrevBd['monthly'])) {
                            $tPrev = $up3PrevBd['monthly'];
                        } elseif (!empty($up3PrevBd['weekly'])) {
                            $tPrev = $isNonSummable 
                                ? (count($up3PrevBd['weekly']) > 0 ? array_sum($up3PrevBd['weekly']) / count($up3PrevBd['weekly']) : 0)
                                : array_sum($up3PrevBd['weekly']);
                        }
                    }
                    $rPrevDirect = $isNonSummable ? ($prevRealMap[$lm->id][$up3->id]['avg'] ?? 0) : ($prevRealMap[$lm->id][$up3->id]['sum'] ?? 0);
                    $rPrev = $rPrevDirect > 0 ? $rPrevDirect : ($isNonSummable ? ($cntRPrevUlp > 0 ? $sumRPrevUlp / $cntRPrevUlp : 0) : $sumRPrevUlp);
                    if ($tPrev > 0) {
                        $defUp3Val = ($isEligibleCarryOver && ($matrixTargetBulanan[$lm->id][$up3->id] ?? 0) > 0) ? max(0, round($tPrev - $rPrev, 2)) : 0;
                    } else {
                        $defUp3Val = ($isEligibleCarryOver && ($matrixTargetBulanan[$lm->id][$up3->id] ?? 0) > 0) ? ($isNonSummable ? ($cntTCur > 0 ? $sumDefUlp / $cntTCur : 0) : round($sumDefUlp, 2)) : 0;
                    }
                    $matrixDefisitBulanLalu[$lm->id][$up3->id] = $isRoundUpCo ? (int)ceil($defUp3Val) : $defUp3Val;
                }
            }

            // C. Target Bulanan Bulan Berjalan & Defisit Bulan Lalu untuk UID (unit 1)
            $wigOfLm = $wigs->where('id', $lm->wig_id)->first();
            $hasUp2dTargets = $up2dUnit && \App\Models\BreakdownLm::where('lm_id', $lm->id)->where('unit_id', $up2dUnit->id)->exists();
            $isWig4 = $hasUp2dTargets
                || ($wigOfLm && preg_match('/(wig\s*[-_]?\s*(4|iv)\b|frequency\s*rate|accident|k3|keselamatan|inspekta|ccv|peningkatan\s*kepuasan\s*pelanggan)/i', $wigOfLm->judul));
            $rollupUp3s = ($isWig4 && $up2dUnit && !$up3s->contains('id', $up2dUnit->id)) ? $up3s->concat([$up2dUnit]) : $up3s;

            if (isset($curMonthlyBdMap[$lm->id][1]) && $curMonthlyBdMap[$lm->id][1] > 0) {
                $matrixTargetBulanan[$lm->id][1] = $curMonthlyBdMap[$lm->id][1];
            } else {
                $sumTUid = 0; $cntTUid = 0;
                foreach ($rollupUp3s as $up3) {
                    $tVal = $matrixTargetBulanan[$lm->id][$up3->id] ?? 0;
                    if ($tVal > 0) { $sumTUid += $tVal; $cntTUid++; }
                }
                $matrixTargetBulanan[$lm->id][1] = $isNonSummable ? ($cntTUid > 0 ? $sumTUid / $cntTUid : 0) : $sumTUid;
            }

            $sumDefUid = 0; $cntDefUid = 0;
            foreach ($rollupUp3s as $up3) {
                $def = $matrixDefisitBulanLalu[$lm->id][$up3->id] ?? 0;
                $sumDefUid += $def;
                $cntDefUid++;
            }
            $defUidVal = ($isEligibleCarryOver && ($matrixTargetBulanan[$lm->id][1] ?? 0) > 0) ? ($isNonSummable ? ($cntDefUid > 0 ? $sumDefUid / $cntDefUid : 0) : round($sumDefUid, 2)) : 0;
            $matrixDefisitBulanLalu[$lm->id][1] = $isRoundUpCo ? (int)ceil($defUidVal) : $defUidVal;
        }

        // Calculate MenangKalah dynamically from Matrix data for THIS SESSION ($sesi_wig->id)
        $wig4TargetEqualsCo = (bool) \Illuminate\Support\Facades\Cache::get('wig4_target_awal_equals_co', false);
        $lmMenangKalah = [];
        foreach ($lms as $lm) {
            $lmMenangKalah[$lm->id] = ['up3' => ['menang' => [], 'kalah' => []], 'ulp' => ['menang' => [], 'kalah' => []]];
        }
        $sid = $sesi_wig->id;
        foreach ($lms as $lm) {
            $isPercent = (($lm->satuan_id ?? null) == 1) || (trim($lm->satuan->name ?? '') === '%');
            $isPolaritasNegatif = strtolower(trim($lm->polaritas ?? 'positif')) === 'negatif' || ($lm->polaritas === '3');
            $wigOfLmCo = $wigs->where('id', $lm->wig_id)->first() ?? ($lm->wig ?? null);
            $isWig4Co = $isWig4Fn($wigOfLmCo);
            $isEligibleCarryOver = !$isPercent && !$isPolaritasNegatif && !$isWig4Co;
            $isNonSummable = $lm->isAverage();

            $wigOfLm = $wigs->where('id', $lm->wig_id)->first() ?? ($lm->wig ?? null);
            $wigJudul = strtolower($wigOfLm->judul ?? '');
            $wigId = (int)($wigOfLm->id ?? $lm->wig_id ?? 0);
            $wigDiv = is_array($wigOfLm->divisi ?? null) ? implode(' ', $wigOfLm->divisi) : (string)($wigOfLm->divisi ?? '');

            $isWig1 = ($wigId === 1) || preg_match('/(wig\s*[-_]?\s*(1|i)\b|penjualan)/i', $wigJudul);
            $isWig2 = ($wigId === 2) || preg_match('/(wig\s*[-_]?\s*(2|ii)\b|piutang)/i', $wigJudul);
            $isWig4 = ($wigId === 4) || preg_match('/(wig\s*[-_]?\s*(4|iv)\b|keandalan|k3|keselamatan)/i', $wigJudul) || str_contains(strtolower($wigDiv), 'k3l');

            preg_match('/LM-?\s*(\d+)/i', $lm->judul_lm ?? '', $m);
            $lmNum = isset($m[1]) ? (int)$m[1] : 0;
            $isRoundUpCo = $isWig1 && ($lmNum === 3);
            $isSpecifiedDecimal = ($isWig1 && in_array($lmNum, [1, 2])) || ($isWig2 && $lmNum === 1) || ($isWig4 && $lmNum === 3);

            $isDecimalLm = (method_exists($lm, 'isDecimal') ? $lm->isDecimal() : false)
                || $isSpecifiedDecimal
                || in_array((int)($lm->satuan_id ?? 0), [1, 7, 8, 13]) 
                || str_contains(strtolower($lm->satuan->name ?? ''), 'mva') 
                || str_contains(strtolower($lm->satuan->name ?? ''), 'kwh') 
                || str_contains(strtolower($lm->satuan->name ?? ''), 'gwh')
                || trim($lm->satuan->name ?? '') === '%'
                || str_contains(strtolower($lm->judul_lm ?? ''), 'daya tersambung')
                || str_contains(strtolower($lm->judul_lm ?? ''), 'smart p2tl')
                || str_contains(strtolower($lm->judul_lm ?? ''), 'mva')
                || str_contains(strtolower($lm->judul_lm ?? ''), 'kwh');

            $ulpTargetPlusCOMaps = [];
            $ulpRealMaps = [];

            // 1. Hitung ULP terlebih dahulu
            foreach ($allUlps as $ulp) {
                $runningCarryOver = 0;
                $kumulatifRealisasi = 0;
                $prevT = 0;
                $targetBulananUnit = $matrixTargetBulanan[$lm->id][$ulp->id] ?? 0;
                $defisitBulanLaluUnit = $matrixDefisitBulanLalu[$lm->id][$ulp->id] ?? 0;

                foreach($sesi_wigs_month as $swIdx => $sw) {
                    $tRaw = (float)($matrixTargets[$lm->id][$ulp->id][$sw->id] ?? 0);
                    $t = $isRoundUpCo ? (int)ceil(round($tRaw, 2)) : $tRaw;
                    $r = (float)($matrixRealisasi[$lm->id][$ulp->id][$sw->id] ?? 0);
                    
                    if ($isPercent) {
                        $targetPlusCarryOver = $t;
                        $runningCarryOver = 0;
                    } elseif ($isPolaritasNegatif) {
                        $targetPlusCarryOver = $t;
                        $runningCarryOver = 0;
                    } elseif ($wig4TargetEqualsCo && $isWig4Co) {
                        $targetPlusCarryOver = $t;
                        $runningCarryOver = 0;
                    } else {
                        if ($swIdx === 0) {
                            $targetPlusCarryOver = round($t + $defisitBulanLaluUnit, 2);
                        } else {
                            if ($targetBulananUnit > 0 && $kumulatifRealisasi >= $targetBulananUnit) {
                                $baseTarget = $t > 0 ? $t : $prevT;
                                $floorTarget = ($isDecimalLm || ($baseTarget != round($baseTarget))) ? ($baseTarget > 0 ? max(0.01, round($baseTarget * 0.10, 2)) : 0) : ($baseTarget > 0 ? max(1, (int)ceil($baseTarget * 0.10)) : 0);
                                $targetPlusCarryOver = $floorTarget;
                            } else {
                                $targetPlusCarryOver = max($t, round($t + $runningCarryOver, 2));
                            }
                        }
                        if ($isRoundUpCo) {
                            $targetPlusCarryOver = (int)ceil(round($targetPlusCarryOver, 2));
                        }
                        $coVal = round($targetPlusCarryOver - $r, 2);
                        $runningCarryOver = $isRoundUpCo ? (int)ceil($coVal) : $coVal;
                    }
                    if ($t > 0) $prevT = $t;
                    $kumulatifRealisasi += $r;
                    $ulpTargetPlusCOMaps[$ulp->id][$sw->id] = $targetPlusCarryOver;
                    $ulpRealMaps[$ulp->id][$sw->id] = $r;

                    if ($sw->id == $sid) {
                        $pct = $calcCapaian($targetPlusCarryOver, $r, $lm->polaritas ?? 'positif');
                        if ($pct !== null) {
                            $lmMenangKalah[$lm->id]['ulp'][$pct >= 100 ? 'menang' : 'kalah'][] = ['name' => $ulp->name, 'score' => $pct];
                        }
                    }
                }
            }

            // 2. Hitung UP3 (Rollup dari ULP jika memiliki anak, atau hitung langsung jika mandiri/UP2D)
            $wigOfLm = $wigs->where('id', $lm->wig_id)->first();
            $hasUp2dTargets = $up2dUnit && \App\Models\BreakdownLm::where('lm_id', $lm->id)->where('unit_id', $up2dUnit->id)->exists();
            $isWig4 = $hasUp2dTargets
                || ($wigOfLm && preg_match('/(wig\s*[-_]?\s*(4|iv)\b|frequency\s*rate|accident|k3|keselamatan|inspekta|ccv|peningkatan\s*kepuasan\s*pelanggan)/i', $wigOfLm->judul));
            $lmUp3s = ($isWig4 && $up2dUnit && !$up3s->contains('id', $up2dUnit->id) && ($isSuperAdmin || !in_array($unitType ?? '', ['UP3', 'ULP']))) ? $up3s->concat([$up2dUnit]) : $up3s;

            foreach ($lmUp3s as $up3) {
                $ulpsOfThisUp3 = $allUlps->where('parent_id', $up3->id);
                $hasUlpTargetsForSid = false;
                if ($ulpsOfThisUp3->isNotEmpty()) {
                    foreach ($ulpsOfThisUp3 as $u) {
                        if (($ulpTargetPlusCOMaps[$u->id][$sid] ?? 0) > 0) {
                            $hasUlpTargetsForSid = true;
                            break;
                        }
                    }
                }
                $useUp3DirectMk = (!$isWig4Co && !empty($up3HasDirectTargets[$lm->id][$up3->id]));
                if ($ulpsOfThisUp3->isNotEmpty() && $hasUlpTargetsForSid && !$useUp3DirectMk) {
                    $targetPlusCarryOver = 0;
                    $realisasi = 0;
                    $cntTarget = 0;
                    $cntReal = 0;
                    foreach ($ulpsOfThisUp3 as $u) {
                        $tU = $ulpTargetPlusCOMaps[$u->id][$sid] ?? 0;
                        $rU = $ulpRealMaps[$u->id][$sid] ?? 0;
                        $targetPlusCarryOver += $tU;
                        $realisasi += $rU;
                        if ($tU > 0) $cntTarget++;
                        if ($rU > 0) $cntReal++;
                    }
                    if ($isNonSummable) {
                        $targetPlusCarryOver = $cntTarget > 0 ? round($targetPlusCarryOver / $cntTarget, 2) : 0;
                        $realisasi = $cntReal > 0 ? round($realisasi / $cntReal, 2) : 0;
                    } else {
                        $targetPlusCarryOver = $isRoundUpCo ? (int)ceil(round($targetPlusCarryOver, 2)) : round($targetPlusCarryOver, 2);
                        $realisasi = round($realisasi, 2);
                    }
                } else {
                    $runningCarryOver = 0;
                    $kumulatifRealisasi = 0;
                    $prevT = 0;
                    $targetBulananUnit = $matrixTargetBulanan[$lm->id][$up3->id] ?? 0;
                    $defisitBulanLaluUnit = $matrixDefisitBulanLalu[$lm->id][$up3->id] ?? 0;
                    $targetPlusCarryOver = 0;
                    $realisasi = 0;

                    foreach($sesi_wigs_month as $swIdx => $sw) {
                        $tRaw = (float)($matrixTargets[$lm->id][$up3->id][$sw->id] ?? 0);
                        $t = $isRoundUpCo ? (int)ceil(round($tRaw, 2)) : $tRaw;
                        $r = (float)($matrixRealisasi[$lm->id][$up3->id][$sw->id] ?? 0);
                        
                        if ($isPercent) {
                            $targetPlusCarryOver = $t;
                            $runningCarryOver = 0;
                        } elseif ($isPolaritasNegatif) {
                            $targetPlusCarryOver = $t;
                            $runningCarryOver = 0;
                        } elseif ($wig4TargetEqualsCo && $isWig4Co) {
                            $targetPlusCarryOver = $t;
                            $runningCarryOver = 0;
                        } else {
                            if ($swIdx === 0) {
                                $targetPlusCarryOver = round($t + $defisitBulanLaluUnit, 2);
                            } else {
                                if ($targetBulananUnit > 0 && $kumulatifRealisasi >= $targetBulananUnit) {
                                    $baseTarget = $t > 0 ? $t : $prevT;
                                    $floorTarget = ($isDecimalLm || ($baseTarget != round($baseTarget))) ? ($baseTarget > 0 ? max(0.01, round($baseTarget * 0.10, 2)) : 0) : ($baseTarget > 0 ? max(1, (int)ceil($baseTarget * 0.10)) : 0);
                                    $targetPlusCarryOver = $floorTarget;
                                } else {
                                    $targetPlusCarryOver = max($t, round($t + $runningCarryOver, 2));
                                }
                            }
                            if ($isRoundUpCo) {
                                $targetPlusCarryOver = (int)ceil(round($targetPlusCarryOver, 2));
                            }
                            $coVal = round($targetPlusCarryOver - $r, 2);
                            $runningCarryOver = $isRoundUpCo ? (int)ceil($coVal) : $coVal;
                        }
                        if ($t > 0) $prevT = $t;
                        $kumulatifRealisasi += $r;

                        if ($sw->id == $sid) {
                            $realisasi = $r;
                            break;
                        }
                    }
                }

                $pct = $calcCapaian($targetPlusCarryOver, $realisasi, $lm->polaritas ?? 'positif');
                if ($pct !== null) {
                    $lmMenangKalah[$lm->id]['up3'][$pct >= 100 ? 'menang' : 'kalah'][] = ['name' => $up3->name, 'score' => $pct];
                }
            }
        }
        foreach ($lms as $lm) {
            foreach (['up3', 'ulp'] as $level) {
                usort($lmMenangKalah[$lm->id][$level]['menang'], fn($a, $b) => $b['score'] <=> $a['score']);
                usort($lmMenangKalah[$lm->id][$level]['kalah'],  fn($a, $b) => $b['score'] <=> $a['score']);
            }
        }

        return view('sesi-wigs.show', compact('sesi_wig', 'previousSesi', 'wigs', 'lms', 'units', 'wig_bulan', 'lm_unit', 'leaderboard', 'lmMenangKalah', 'presenters', 'up3s', 'filteredUp3sByWig', 'allUlps', 'sesi_wigs_matrix', 'sesi_wigs_month', 'matrixTargets', 'matrixRealisasi', 'matrixKomitmen', 'isUlpLevel', 'isUp3Level', 'userMatrixGroup', 'canEditSesiWig', 'wigUnitData', 'targetBulan', 'prevBulan', 'calcCapaian', 'matrixTargetBulanan', 'matrixDefisitBulanLalu', 'wig4TargetEqualsCo', 'up3HasDirectTargets'));
    }

    public function drawPresenter(Request $request, SesiWig $sesi_wig)
    {
        $request->validate([
            'type' => 'required|in:ULP,UP3',
        ]);

        $type = $request->type;
        $tahun = $sesi_wig->tahun;
        $bulan = $sesi_wig->bulan;

        // 1. Get all units of the requested type
        $allUnits = \App\Models\MasterUnit::where('type', $type)->get();

        // 2. Get unit IDs that have already presented this month
        $presentedUnitIds = \Illuminate\Support\Facades\DB::table('sesi_wig_presenters')
            ->join('sesi_wigs', 'sesi_wigs.id', '=', 'sesi_wig_presenters.sesi_wig_id')
            ->where('sesi_wigs.tahun', $tahun)
            ->where('sesi_wigs.bulan', $bulan)
            ->pluck('sesi_wig_presenters.unit_id')
            ->toArray();

        // Detach existing presenters of this type for this session (so we can redraw)
        $currentPresenters = $sesi_wig->presenters()->where('type', $type)->get();
        if ($currentPresenters->isNotEmpty()) {
            $sesi_wig->presenters()->detach($currentPresenters->pluck('id'));
        }

        // 3. Filter eligible units
        $eligibleUnits = $allUnits->whereNotIn('id', $presentedUnitIds)->values();

        if ($eligibleUnits->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => "Semua unit {$type} sudah presentasi bulan ini!"
            ], 400);
        }

        // 4. Randomly pick one
        $winner = $eligibleUnits->random();

        // 5. Save to database
        $sesi_wig->presenters()->attach($winner->id);

        return response()->json([
            'success' => true,
            'winner' => $winner,
            'candidates' => $eligibleUnits->map(fn($u) => $u->name)->toArray()
        ]);
    }

    public function saveKomitmen(Request $request, SesiWig $sesi_wig)
    {
        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || strtolower($user->role_name ?? '') === 'super admin');
        $isUIDAdmin = $user && ($user->hasAnyRole(['Super Admin', 'Perencanaan UID']) || in_array($user->role_name, ['Super Admin', 'Perencanaan UID']) || strtolower($user->role_name ?? '') === 'super admin' || strtolower($user->role_name ?? '') === 'perencanaan uid');
        $isUnlocked = (bool) $sesi_wig->is_komitmen_unlocked;

        if (!$isSuperAdmin && !$isUIDAdmin && !$isUnlocked) {
            return response()->json([
                'success' => false,
                'message' => 'Pengisian komitmen untuk sesi ini sedang dinonaktifkan oleh Perencanaan UID.'
            ], 403);
        }

        $request->validate([
            'lm_id' => 'required|exists:master_lms,id',
            'unit_id' => 'required|exists:master_units,id',
            'komitmen' => 'nullable',
            'carry_over' => 'nullable',
        ]);

        SesiWigKomitmen::updateOrCreate(
            [
                'sesi_wig_id' => $sesi_wig->id,
                'lm_id' => $request->lm_id,
                'unit_id' => $request->unit_id,
            ],
            [
                'komitmen' => ($request->komitmen !== null && $request->komitmen !== '') ? round((float)$request->komitmen, 2) : null,
                'carry_over' => ($request->carry_over !== null && $request->carry_over !== '') ? round((float)$request->carry_over, 2) : null,
            ]
        );

        return response()->json(['success' => true]);
    }

    public function deleteKomitmen(Request $request, SesiWig $sesi_wig)
    {
        $user = auth()->user();
        $isSuperAdmin = $user && ($user->hasRole('Super Admin') || strtolower($user->role_name ?? '') === 'super admin');
        $isUIDAdmin = $user && ($user->hasAnyRole(['Super Admin', 'Perencanaan UID']) || in_array($user->role_name, ['Super Admin', 'Perencanaan UID']) || strtolower($user->role_name ?? '') === 'super admin' || strtolower($user->role_name ?? '') === 'perencanaan uid');
        $isUnlocked = (bool) $sesi_wig->is_komitmen_unlocked;

        if (!$isSuperAdmin && !$isUIDAdmin && !$isUnlocked) {
            return response()->json([
                'success' => false,
                'message' => 'Pengisian komitmen untuk sesi ini sedang dinonaktifkan oleh Perencanaan UID.'
            ], 403);
        }

        $request->validate([
            'lm_id' => 'required|exists:master_lms,id',
            'unit_id' => 'required|exists:master_units,id',
        ]);

        $komitmen = SesiWigKomitmen::where('sesi_wig_id', $sesi_wig->id)
            ->where('lm_id', $request->lm_id)
            ->where('unit_id', $request->unit_id)
            ->first();

        if ($komitmen) {
            $komitmen->delete();
        }

        return response()->json(['success' => true]);
    }

    public function setPresenter(Request $request, SesiWig $sesi_wig)
    {
        $request->validate([
            'up3_id' => 'nullable|exists:master_units,id',
            'ulp_id' => 'nullable|exists:master_units,id',
        ]);

        $presenterIds = array_filter([$request->up3_id, $request->ulp_id]);
        $sesi_wig->presenters()->sync($presenterIds);

        return redirect()->back()->with('success', 'Presenter sesi berhasil disimpan.');
    }

    public function toggleKomitmenLock(Request $request, SesiWig $sesi_wig)
    {
        $user = auth()->user();
        $isUIDAdmin = $user && (
            $user->hasAnyRole(['Super Admin', 'Perencanaan UID']) ||
            in_array($user->role_name, ['Super Admin', 'Perencanaan UID']) ||
            strtolower($user->role_name ?? '') === 'super admin' ||
            strtolower($user->role_name ?? '') === 'perencanaan uid'
        );

        if (!$isUIDAdmin) {
            abort(403, 'Akses Ditolak: Hanya Super Admin dan Perencanaan UID yang dapat mengubah status pengisian komitmen.');
        }

        $sesi_wig->is_komitmen_unlocked = !$sesi_wig->is_komitmen_unlocked;
        $sesi_wig->save();

        $msg = $sesi_wig->is_komitmen_unlocked
            ? "Akses pengisian komitmen untuk {$sesi_wig->nama_sesi} berhasil DIAKTIFKAN."
            : "Akses pengisian komitmen untuk {$sesi_wig->nama_sesi} berhasil DINONAKTIFKAN.";

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'is_unlocked' => $sesi_wig->is_komitmen_unlocked,
                'message' => $msg,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }

    public function toggleWig4TargetMode(Request $request)
    {
        $user = auth()->user();
        $isUIDAdmin = $user && (
            $user->hasAnyRole(['Super Admin', 'Perencanaan UID']) ||
            in_array($user->role_name, ['Super Admin', 'Perencanaan UID']) ||
            strtolower($user->role_name ?? '') === 'super admin' ||
            strtolower($user->role_name ?? '') === 'perencanaan uid'
        );

        if (!$isUIDAdmin) {
            abort(403, 'Akses Ditolak: Hanya Super Admin dan Perencanaan UID yang dapat mengubah mode perhitungan WIG 4.');
        }

        $current = (bool) \Illuminate\Support\Facades\Cache::get('wig4_target_awal_equals_co', false);
        $next = !$current;
        \Illuminate\Support\Facades\Cache::forever('wig4_target_awal_equals_co', $next);

        $msg = $next
            ? 'Mode WIG 4 (Target Awal = Target + CO setiap minggu, tanpa target bulanan & floor 10%) berhasil DIAKTIFKAN.'
            : 'Mode WIG 4 dikembalikan ke perhitungan STANDAR (existing).';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'wig4_target_equals_co' => $next,
                'message' => $msg,
            ]);
        }

        return redirect()->back()->with('success', $msg);
    }
}
