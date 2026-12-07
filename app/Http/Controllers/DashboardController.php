<?php
namespace App\Http\Controllers;

use App\Models\MasterWig;
use App\Models\MasterLm;
use App\Models\Realisasi;
use App\Models\MasterUnit;
use App\Models\MasterPeriode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $userRole = auth()->user()->role_name ?? (auth()->user()->roles->pluck('name')->first() ?? '');

        $selectedDivisi = $request->query('divisi');
        $selectedUp3    = $request->query('up3_id');
        $selectedUlp    = $request->query('ulp_id');
        $bulan          = (int) $request->query('bulan', date('n'));
        $tahun          = (int) $request->query('tahun', date('Y'));
        $periodeWig     = $request->query('periode_wig', 'bulanan');

        $periodeStart = Carbon::createFromDate($tahun, $bulan, 1)->startOfMonth()->format('Y-m-d');
        $periodeEnd   = Carbon::createFromDate($tahun, $bulan, 1)->endOfMonth()->format('Y-m-d');

        // ── Filter UI Data ──────────────────────────────────────────────────────
        $rawDivisions = MasterWig::select('divisi')->whereNotNull('divisi')->pluck('divisi');
        $divisions = collect();
        foreach ($rawDivisions as $raw) {
            $divs = is_array($raw) ? $raw : json_decode($raw, true);
            $divs = is_array($divs) ? $divs : [$raw];
            foreach ($divs as $d) {
                if (!empty($d) && !$divisions->contains($d)) {
                    $divisions->push($d);
                }
            }
        }
        $divisions = $divisions->sort()->values();
        $up3s      = MasterUnit::where('type', 'UP3')->orderBy('name')->get();
        $ulpsQuery = MasterUnit::where('type', 'ULP')->orderBy('name');
        if ($selectedUp3) $ulpsQuery->where('parent_id', $selectedUp3);
        $ulps    = $ulpsQuery->get();
        $allUlps = MasterUnit::where('type', 'ULP')->orderBy('name')->get();
        $up2dUnit = MasterUnit::where('type', 'UP2D')->first();

        // ── Quick Stats ─────────────────────────────────────────────────────────
        $totalWigs = MasterWig::where('is_approved', 1)->count();
        $totalLms  = MasterLm::where('is_approved', 1)->count();

        $realCountQ = Realisasi::whereMonth('tanggal_input', $bulan)->whereYear('tanggal_input', $tahun);
        if ($selectedUlp) {
            $realCountQ->where('unit_id', $selectedUlp);
        } elseif ($selectedUp3) {
            $realCountQ->whereIn('unit_id', function ($q) use ($selectedUp3) {
                $q->select('id')->from('master_units')->where('id', $selectedUp3)->orWhere('parent_id', $selectedUp3);
            });
        }
        $totalRealisasis = $realCountQ->count();

        // ── Build unit_id filter list for current scope ─────────────────────────
        if ($selectedUlp) {
            $scopedUnitIds = [$selectedUlp];
        } elseif ($selectedUp3) {
            $scopedUnitIds = MasterUnit::where('id', $selectedUp3)
                ->orWhere('parent_id', $selectedUp3)
                ->pluck('id')->toArray();
        } else {
            $scopedUnitIds = null; // null = no unit filter
        }

        // ── Pre-aggregate Targets (breakdowns) ─────────────────────────────────
        $bdQuery = DB::table('breakdown_lms')
            ->where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->whereRaw('DATEDIFF(periode_end, periode_start) >= 20')
            ->select('lm_id', 'unit_id', DB::raw('SUM(angka_target) as target'))
            ->groupBy('lm_id', 'unit_id')
            ->get();

        // ── Pre-aggregate Realisasi ────────────────────────────────────────────
        $realBaseQuery = DB::table('realisasis')
            ->whereMonth('tanggal_input', $bulan)
            ->whereYear('tanggal_input', $tahun);
        // Determine non-summable LMs (e.g. percentage, minutes) to average instead of sum
        $nonSummableLmSatuans = [1, 2, 14];
        $lmsData = \App\Models\MasterLm::activeInMonth((int)$bulan)->get();
        $isNonSummable = [];
        foreach ($lmsData as $lmData) {
            $isNonSummable[$lmData->id] = $lmData->isAverage();
        }

        if ($scopedUnitIds !== null) {
            $realBaseQuery->whereIn('unit_id', $scopedUnitIds);
        }
        $realQuery = (clone $realBaseQuery)
            ->select('lm_id', 'unit_id', DB::raw('SUM(angka_realisasi) as realisasi, COUNT(angka_realisasi) as cnt'))
            ->groupBy('lm_id', 'unit_id')
            ->get();

        // Build fast lookup maps  [unit_id][lm_id] => value
        $bdMap   = [];
        foreach ($bdQuery as $row) {
            $bdMap[$row->unit_id][$row->lm_id] = (float) $row->target;
        }
        $realMap = [];
        foreach ($realQuery as $row) {
            $val = (float) $row->realisasi;
            if (!empty($isNonSummable[$row->lm_id]) && $row->cnt > 0) {
                $val /= $row->cnt;
            }
            $realMap[$row->unit_id][$row->lm_id] = $val;
        }

        // ── Build scoped target map for current scope ──────────────────────────
        // Merged: aggregate target & realisasi per lm_id for current scope
        $scopedTarget   = [];   // [lm_id] => target
        $scopedRealisasi = [];  // [lm_id] => realisasi

        if ($scopedUnitIds !== null) {

            // Target: Get target for the explicitly selected unit only (prevent double counting with children)
            $targetUnitForScope = $selectedUlp ? $selectedUlp : $selectedUp3;
            if (isset($bdMap[$targetUnitForScope])) {
                foreach ($bdMap[$targetUnitForScope] as $lmId => $t) {
                    $scopedTarget[$lmId] = ($scopedTarget[$lmId] ?? 0) + $t;
                }
            }
            // Fallback: if no direct target, rollup from children
            if (empty($scopedTarget) && $selectedUp3) {
                $childIds = \App\Models\MasterUnit::where('parent_id', $selectedUp3)->pluck('id')->toArray();
                $cCount = [];
                foreach ($childIds as $cId) {
                    if (!isset($bdMap[$cId])) continue;
                    foreach ($bdMap[$cId] as $lmId => $t) {
                        $scopedTarget[$lmId] = ($scopedTarget[$lmId] ?? 0) + $t;
                        $cCount[$lmId] = ($cCount[$lmId] ?? 0) + 1;
                    }
                }
                foreach ($cCount as $lmId => $count) {
                    if (!empty($isNonSummable[$lmId]) && $count > 0) {
                        $scopedTarget[$lmId] /= $count;
                    }
                }
            }
            
            // For Realisasi: Aggregate across all relevant units (Bottom-Up)
            $rCount = [];
            foreach ($scopedUnitIds as $uid) {
                foreach ($realMap[$uid] ?? [] as $lmId => $r) {
                    $scopedRealisasi[$lmId] = ($scopedRealisasi[$lmId] ?? 0) + $r;
                    $rCount[$lmId] = ($rCount[$lmId] ?? 0) + 1;
                }
            }
            foreach ($rCount as $lmId => $count) {
                if (!empty($isNonSummable[$lmId]) && $count > 0) {
                    $scopedRealisasi[$lmId] /= $count;
                }
            }
        } else {
            // All units - Cascade aggregation helper to prevent double-counting across levels
            $uidUnits = \App\Models\MasterUnit::where('type', 'UID')->pluck('id')->toArray();
            $up3Ids = \App\Models\MasterUnit::whereIn('type', ['UP3', 'UP2D', 'UP2K'])->pluck('id')->toArray();
            $ulpIds = \App\Models\MasterUnit::where('type', 'ULP')->pluck('id')->toArray();

            $cascadeSum = function($map) use ($uidUnits, $up3Ids, $ulpIds, $isNonSummable) {
                $res = [];
                $levelMap = []; 
                foreach ($uidUnits as $uid) {
                    foreach ($map[$uid] ?? [] as $lmId => $val) {
                        $res[$lmId] = ($res[$lmId] ?? 0) + $val;
                        $levelMap[$lmId] = 'UID';
                    }
                }
                $up3Sums = [];
                $up3Counts = [];
                foreach ($up3Ids as $up3) {
                    foreach ($map[$up3] ?? [] as $lmId => $val) {
                        if (!isset($levelMap[$lmId])) {
                            $up3Sums[$lmId] = ($up3Sums[$lmId] ?? 0) + $val;
                            $up3Counts[$lmId] = ($up3Counts[$lmId] ?? 0) + 1;
                        }
                    }
                }
                foreach ($up3Sums as $lmId => $val) {
                    $isAvg = $isNonSummable[$lmId] ?? false;
                    $res[$lmId] = ($isAvg && $up3Counts[$lmId] > 0) ? ($val / $up3Counts[$lmId]) : $val;
                    $levelMap[$lmId] = 'UP3';
                }
                $ulpSums = [];
                $ulpCounts = [];
                foreach ($ulpIds as $ulp) {
                    foreach ($map[$ulp] ?? [] as $lmId => $val) {
                        if (!isset($levelMap[$lmId])) {
                            $ulpSums[$lmId] = ($ulpSums[$lmId] ?? 0) + $val;
                            $ulpCounts[$lmId] = ($ulpCounts[$lmId] ?? 0) + 1;
                        }
                    }
                }
                foreach ($ulpSums as $lmId => $val) {
                    $isAvg = $isNonSummable[$lmId] ?? false;
                    $res[$lmId] = ($isAvg && $ulpCounts[$lmId] > 0) ? ($val / $ulpCounts[$lmId]) : $val;
                    $levelMap[$lmId] = 'ULP';
                }
                return $res;
            };

            $scopedTarget = $cascadeSum($bdMap);
            $scopedRealisasi = $cascadeSum($realMap);
        }

        // ── WIG Progresses ─────────────────────────────────────────────────────
        $wigQuery = MasterWig::where('is_approved', 1)->with(['satuan', 'masterLms' => function ($q) use ($bulan) {
            $q->where('is_approved', 1)->activeInMonth((int)$bulan)->with('satuan');
        }]);
        if ($selectedDivisi) $wigQuery->whereJsonContains('divisi', $selectedDivisi);
        $wigs = $wigQuery->get()->each(function($wig) {
            $wig->setRelation('masterLms', $wig->masterLms->sortBy(function($lm) {
                preg_match('/LM-?(\d+)/i', $lm->judul_lm, $m);
                return (int)($m[1] ?? 999);
            })->values());
        });

        $wigProgresses = [];
        foreach ($wigs as $wig) {
            $totalPct = 0;
            $count    = 0;
            $lmDetails = [];

            foreach ($wig->masterLms as $lm) {
                $target      = $scopedTarget[$lm->id] ?? 0;
                $realisasi   = $scopedRealisasi[$lm->id] ?? 0;
                $pct = 0;
                $lmPolaritas = strtolower(trim($lm->polaritas ?? 'positif'));

                if ($target >= 0) {
                    if ($lmPolaritas === 'negatif' || $lmPolaritas === '3') {
                        if ($target == 0) {
                            $pct = ($realisasi == 0) ? 100 : 0;
                        } else {
                            $pct = ($realisasi == 0) ? 100 : ($target / $realisasi) * 100;
                        }
                    } else {
                        if ($target == 0) {
                            $pct = ($realisasi > 0) ? 100 : 0;
                        } else {
                            $pct = ($realisasi / $target) * 100;
                        }
                    }
                    $totalPct += $pct;
                    $count++;
                }

                $lmDetails[] = [
                    'id'        => $lm->id,
                    'judul'     => $lm->judul_lm,
                    'target'    => $target,
                    'realisasi' => $realisasi,
                    'progress'  => round($pct, 1),
                    'satuan'    => $lm->satuan->name ?? '',
                    'polaritas' => $lm->polaritas ?? 'positif',
                ];
            }

            // Calculate WIG Progress based on Target (Bulanan or Tahunan) and Realisasi
            $wigTargetQuery = DB::table('breakdown_wigs')->where('wig_id', $wig->id)->where('tahun', $tahun);
            if ($scopedUnitIds !== null) {
                $wigTargetQuery->whereIn('unit_id', $scopedUnitIds);
            } else {
                $uidUnits = \App\Models\MasterUnit::where('type', 'UID')->pluck('id')->toArray();
                if (!empty($uidUnits)) {
                    $wigTargetQuery->whereIn('unit_id', $uidUnits);
                }
            }
            
            if ($periodeWig === 'bulanan') {
                $bulanNamesFull = [1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mei', 6 => 'jun', 7 => 'jul', 8 => 'agu', 9 => 'sep', 10 => 'okt', 11 => 'nov', 12 => 'des'];
                $colTarget = 'target_' . $bulanNamesFull[$bulan];
                $wigTarget = (float) $wigTargetQuery->sum($colTarget);
            } else {
                $wigTarget = (float) $wigTargetQuery->sum('target_tahunan');
            }
            
            // Fallback to global WIG target if no breakdown target is found (only for tahunan)
            if ($wigTarget == 0 && $periodeWig !== 'bulanan') {
                $wigTarget = $wig->angka_target;
            }

            $wigRealQuery = DB::table('realisasi_wigs')
                ->where('wig_id', $wig->id)
                ->where('tahun', $tahun);
                
            if ($periodeWig === 'bulanan') {
                $wigRealQuery->where('bulan', $bulan);
            } else {
                $wigRealQuery->where('bulan', '<=', $bulan);
            }
            
            $satuanAvgIds = [1, 2, 14]; // %, Menit, Menit/plg
            $isAvg = in_array($wig->satuan_id, $satuanAvgIds);
            
            if ($scopedUnitIds !== null) {
                $wigRealQuery->whereIn('unit_id', $scopedUnitIds);
                if ($isAvg) {
                    $wigRealisasi = (float) $wigRealQuery->avg('angka_realisasi');
                } else {
                    $wigRealisasi = (float) $wigRealQuery->sum('angka_realisasi');
                }
            } else {
                $uidUnits = \App\Models\MasterUnit::where('type', 'UID')->pluck('id')->toArray();
                $uidUnitId = !empty($uidUnits) ? $uidUnits[0] : 1;
                
                $hasUid = (clone $wigRealQuery)->where('unit_id', $uidUnitId)->exists();
                if ($hasUid) {
                    $uidQuery = (clone $wigRealQuery)->where('unit_id', $uidUnitId);
                    $wigRealisasi = $isAvg ? (float) $uidQuery->avg('angka_realisasi') : (float) $uidQuery->sum('angka_realisasi');
                } else {
                    $up3Query = (clone $wigRealQuery)->where('unit_id', '!=', $uidUnitId);
                    $wigRealisasi = $isAvg ? (float) $up3Query->avg('angka_realisasi') : (float) $up3Query->sum('angka_realisasi');
                }
            }

            $wigProgress = 0;
            $wigPolaritas = strtolower(trim($wig->polaritas ?? 'positif'));
            
            if ($wigTarget >= 0) {
                if ($wigPolaritas === 'negatif' || $wigPolaritas === '3') {
                    if ($wigTarget == 0) {
                        $wigProgress = ($wigRealisasi == 0) ? 100 : 0;
                    } else {
                        $wigProgress = ($wigRealisasi == 0) ? 100 : ($wigTarget / $wigRealisasi) * 100;
                    }
                } else {
                    if ($wigTarget == 0) {
                        $wigProgress = ($wigRealisasi > 0) ? 100 : 0;
                    } else {
                        $wigProgress = ($wigRealisasi / $wigTarget) * 100;
                    }
                }
            }

            $wigProgresses[] = [
                'id'          => $wig->id,
                'judul'       => $wig->judul,
                'deskripsi'   => $wig->deskripsi,
                'angka_target' => $wigTarget, // Updated to show scoped target if applicable
                'angka_realisasi' => $wigRealisasi,
                'satuan'      => $wig->satuan->name ?? '',
                'polaritas'   => $wig->polaritas,
                'progress'    => round($wigProgress, 1),
                'lm_count'    => $count,
                'lms'         => $lmDetails,
            ];
        }

        // ── Leaderboard (Top 10 ULP by total realisasi this month) ───────────
        $leaderboardScores = DB::table('realisasis')
            ->whereMonth('tanggal_input', $bulan)
            ->whereYear('tanggal_input', $tahun)
            ->select('unit_id', DB::raw('SUM(angka_realisasi) as score'))
            ->groupBy('unit_id')
            ->pluck('score', 'unit_id')->toArray();

        $leaderboard = [];
        foreach ($allUlps as $ulp) {
            $leaderboard[] = ['unit' => $ulp->name, 'score' => $leaderboardScores[$ulp->id] ?? 0];
        }
        usort($leaderboard, fn($a, $b) => $b['score'] <=> $a['score']);
        foreach ($leaderboard as $idx => &$item) {
            $item['rank'] = $idx + 1;
        }
        if (count($leaderboard) > 10) {
            $leaderboard = array_merge(array_slice($leaderboard, 0, 5), array_slice($leaderboard, -5));
        }

        $leaderboardUp3 = [];
        foreach ($up3s as $up3) {
            $childIds = $allUlps->where('parent_id', $up3->id)->pluck('id')->toArray();
            $up3Score = 0;
            foreach ($childIds as $cId) {
                $up3Score += $leaderboardScores[$cId] ?? 0;
            }
            $up3Score += $leaderboardScores[$up3->id] ?? 0;
            $leaderboardUp3[] = ['unit' => $up3->name, 'score' => $up3Score];
        }
        usort($leaderboardUp3, fn($a, $b) => $b['score'] <=> $a['score']);
        foreach ($leaderboardUp3 as $idx => &$item) {
            $item['rank'] = $idx + 1;
        }
        if (count($leaderboardUp3) > 10) {
            $leaderboardUp3 = array_merge(array_slice($leaderboardUp3, 0, 5), array_slice($leaderboardUp3, -5));
        }

        // ── Map Data (moved to latestSesiWig block) ───────────────────────────
        $mapData = [];

        // ── Menang / Kalah ─────────────────────────────────────────────────────
        $menangKalah = ['divisi' => ['menang' => [], 'kalah' => []], 'up3' => ['menang' => [], 'kalah' => []], 'ulp' => ['menang' => [], 'kalah' => []]];

        // Divisi – reuse already-loaded $wigs + scoped maps
        $divisiData = [];
        foreach ($wigs as $wig) {
            $divs = is_array($wig->divisi) ? $wig->divisi : json_decode($wig->divisi, true);
            $divs = is_array($divs) ? $divs : [$wig->divisi ?? 'Lainnya'];
            
            $totalPct = 0; $count = 0;
            foreach ($wig->masterLms as $lm) {
                $target = (float) ($scopedTarget[$lm->id] ?? 0);
                if ($target > 0) {
                    $pct = min((float) ($scopedRealisasi[$lm->id] ?? 0) / $target * 100, 100);
                    $totalPct += $pct; $count++;
                }
            }
            $avg = $count > 0 ? round($totalPct / $count, 1) : 0;
            
            foreach ($divs as $name) {
                $divisiData[$name]['total'] = ($divisiData[$name]['total'] ?? 0) + $avg;
                $divisiData[$name]['count'] = ($divisiData[$name]['count'] ?? 0) + 1;
            }
        }
        foreach ($divisiData as $name => $d) {
            $avg = round($d['total'] / $d['count'], 1);
            $menangKalah['divisi'][$avg >= 100 ? 'menang' : 'kalah'][] = ['name' => $name, 'score' => $avg];
        }

        // UP3 – use bdMap (per-UP3 targets) + combined realMap for UP3+children
        foreach ($up3s as $up3) {
            $up3Targets = $bdMap[$up3->id] ?? [];
            if (empty($up3Targets)) continue;

            $childIds = $allUlps->where('parent_id', $up3->id)->pluck('id')->toArray();
            $totalPct = 0; $count = 0;
            foreach ($up3Targets as $lmId => $target) {
                if ($target <= 0) continue;
                $sum = $realMap[$up3->id][$lmId] ?? 0;
                foreach ($childIds as $cId) $sum += $realMap[$cId][$lmId] ?? 0;
                $totalPct += min($sum / $target * 100, 100); $count++;
            }
            $avg = $count > 0 ? round($totalPct / $count, 1) : 0;
            $menangKalah['up3'][$avg >= 100 ? 'menang' : 'kalah'][] = ['name' => $up3->name, 'score' => $avg];
        }

        // ULP
        foreach ($allUlps as $ulp) {
            $ulpTargets = $bdMap[$ulp->id] ?? [];
            if (empty($ulpTargets)) continue;

            $totalPct = 0; $count = 0;
            foreach ($ulpTargets as $lmId => $target) {
                if ($target <= 0) continue;
                $sum = $realMap[$ulp->id][$lmId] ?? 0;
                $totalPct += min($sum / $target * 100, 100); $count++;
            }
            $avg = $count > 0 ? round($totalPct / $count, 1) : 0;
            $menangKalah['ulp'][$avg >= 100 ? 'menang' : 'kalah'][] = ['name' => $ulp->name, 'score' => $avg];
        }

        // ── Trend Data Calculation (Jan to Current Month) ──
        $trendData = [
            'labels' => [],
            'wig_progress' => [],
        ];
        
        foreach ($wigs as $wig) {
            $trendData['wig_progress'][$wig->id] = ['name' => $wig->judul, 'data' => []];
        }

        $bulanNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

        $maxBulan = max(1, $bulan);
        for ($m = 1; $m <= $maxBulan; $m++) {
            $trendData['labels'][] = $bulanNames[$m - 1];
            $tPeriodeStart = sprintf('%04d-%02d-01', $tahun, $m);
            $tPeriodeEnd = date('Y-m-t', strtotime($tPeriodeStart));
            
            $tBdQuery = DB::table('breakdown_lms')
                ->where('bulan', $m)
                ->where('tahun', $tahun)
                ->whereRaw('DATEDIFF(periode_end, periode_start) >= 20')
                ->select('lm_id', 'unit_id', DB::raw('SUM(angka_target) as target'))
                ->groupBy('lm_id', 'unit_id')
                ->get();
            $tBdMap = [];
            foreach ($tBdQuery as $row) {
                $tBdMap[$row->unit_id][$row->lm_id] = (float) $row->target;
            }
            
            $tRealBaseQuery = DB::table('realisasis')->whereMonth('tanggal_input', $m)->whereYear('tanggal_input', $tahun);
            if ($scopedUnitIds !== null) {
                $tRealBaseQuery->whereIn('unit_id', $scopedUnitIds);
            }
            $tRealQuery = $tRealBaseQuery->select('lm_id', 'unit_id', DB::raw('SUM(angka_realisasi) as realisasi, COUNT(angka_realisasi) as cnt'))
                ->groupBy('lm_id', 'unit_id')
                ->get();
            $tRealMap = [];
            foreach ($tRealQuery as $row) {
                $val = (float) $row->realisasi;
                if (!empty($isNonSummable[$row->lm_id]) && $row->cnt > 0) {
                    $val /= $row->cnt;
                }
                $tRealMap[$row->unit_id][$row->lm_id] = $val;
            }
            
            $tScopedTarget = [];
            $tScopedRealisasi = [];
            if ($scopedUnitIds !== null) {
                $targetUnitForScope = $selectedUlp ? $selectedUlp : $selectedUp3;
                foreach ($tBdMap[$targetUnitForScope] ?? [] as $lmId => $t) {
                    $tScopedTarget[$lmId] = ($tScopedTarget[$lmId] ?? 0) + $t;
                }
                // Fallback: if no direct target, rollup from children
                if (empty($tScopedTarget) && $selectedUp3) {
                    $childIds = \App\Models\MasterUnit::where('parent_id', $selectedUp3)->pluck('id')->toArray();
                    $cCount = [];
                    foreach ($childIds as $cId) {
                        foreach ($tBdMap[$cId] ?? [] as $lmId => $t) {
                            $tScopedTarget[$lmId] = ($tScopedTarget[$lmId] ?? 0) + $t;
                            $cCount[$lmId] = ($cCount[$lmId] ?? 0) + 1;
                        }
                    }
                    foreach ($cCount as $lmId => $count) {
                        if (!empty($isNonSummable[$lmId]) && $count > 0) {
                            $tScopedTarget[$lmId] /= $count;
                        }
                    }
                }
                $rCount = [];
                foreach ($scopedUnitIds as $uid) {
                    foreach ($tRealMap[$uid] ?? [] as $lmId => $r) {
                        $tScopedRealisasi[$lmId] = ($tScopedRealisasi[$lmId] ?? 0) + $r;
                        $rCount[$lmId] = ($rCount[$lmId] ?? 0) + 1;
                    }
                }
                foreach ($rCount as $lmId => $count) {
                    if (!empty($isNonSummable[$lmId]) && $count > 0) {
                        $tScopedRealisasi[$lmId] /= $count;
                    }
                }
            } else {
                // All units - cascade aggregation
                $tScopedTarget = isset($cascadeSum) ? $cascadeSum($tBdMap) : [];
                $tScopedRealisasi = isset($cascadeSum) ? $cascadeSum($tRealMap) : [];
            }

            
            $bulanNamesFull = [1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'mei', 6 => 'jun', 7 => 'jul', 8 => 'agu', 9 => 'sep', 10 => 'okt', 11 => 'nov', 12 => 'des'];
            $colTarget = 'target_' . $bulanNamesFull[$m];
            
            // Get WIG target for month $m
            $tWigTargetQuery = DB::table('breakdown_wigs')->where('tahun', $tahun);
            if ($scopedUnitIds !== null) {
                $tWigTargetQuery->whereIn('unit_id', $scopedUnitIds);
            } else {
                $uidUnits = \App\Models\MasterUnit::where('type', 'UID')->pluck('id')->toArray();
                if (!empty($uidUnits)) {
                    $tWigTargetQuery->whereIn('unit_id', $uidUnits);
                }
            }
            $tWigTargets = $tWigTargetQuery->select('wig_id', DB::raw("SUM($colTarget) as total_target"))->groupBy('wig_id')->pluck('total_target', 'wig_id')->toArray();
            
            // Get WIG realisasi for month $m
            $tWigRealQuery = DB::table('realisasi_wigs')->where('tahun', $tahun)->where('bulan', $m);
            $tWigRealisasisSum = [];
            $tWigRealisasisAvg = [];
            
            if ($scopedUnitIds !== null) {
                $tWigRealQuery->whereIn('unit_id', $scopedUnitIds);
                $tWigRealisasisSum = clone $tWigRealQuery->select('wig_id', DB::raw('SUM(angka_realisasi) as total_realisasi'))->groupBy('wig_id')->pluck('total_realisasi', 'wig_id')->toArray();
                $tWigRealisasisAvg = clone $tWigRealQuery->select('wig_id', DB::raw('AVG(angka_realisasi) as total_realisasi'))->groupBy('wig_id')->pluck('total_realisasi', 'wig_id')->toArray();
            } else {
                $uidUnits = \App\Models\MasterUnit::where('type', 'UID')->pluck('id')->toArray();
                $uidUnitId = !empty($uidUnits) ? $uidUnits[0] : 1;
                
                $allRealisasis = $tWigRealQuery->get();
                foreach($wigs as $w) {
                    $wReals = $allRealisasis->where('wig_id', $w->id);
                    $uidWReals = $wReals->where('unit_id', $uidUnitId);
                    if ($uidWReals->count() > 0) {
                        $tWigRealisasisSum[$w->id] = $uidWReals->sum('angka_realisasi');
                        $tWigRealisasisAvg[$w->id] = $uidWReals->avg('angka_realisasi');
                    } else {
                        $up3WReals = $wReals->where('unit_id', '!=', $uidUnitId);
                        $tWigRealisasisSum[$w->id] = $up3WReals->sum('angka_realisasi');
                        $tWigRealisasisAvg[$w->id] = $up3WReals->avg('angka_realisasi');
                    }
                }
            }

            foreach ($wigs as $wig) {
                $target = (float) ($tWigTargets[$wig->id] ?? 0);
                $realisasi = 0;
                $satuanAvgIds = [1, 2, 14]; // %, Menit, Menit/plg
                $isAvg = in_array($wig->satuan_id, $satuanAvgIds);
                if ($isAvg) {
                    $realisasi = (float) ($tWigRealisasisAvg[$wig->id] ?? 0);
                } else {
                    $realisasi = (float) ($tWigRealisasisSum[$wig->id] ?? 0);
                }
                $wigPolaritas = strtolower(trim($wig->polaritas ?? 'positif'));
                $pct = 0;
                
                if ($target >= 0) {
                    if ($wigPolaritas === 'negatif' || $wigPolaritas === '3') {
                        if ($target == 0) {
                            $pct = ($realisasi == 0) ? 100 : 0;
                        } else {
                            $pct = ($realisasi == 0) ? 100 : ($target / $realisasi) * 100;
                        }
                    } else {
                        if ($target == 0) {
                            $pct = ($realisasi > 0) ? 100 : 0;
                        } else {
                            $pct = ($realisasi / $target) * 100;
                        }
                    }
                }
                
                $trendData['wig_progress'][$wig->id]['data'][] = round($pct, 1);
            }
        }

        // Sort all scoreboard levels
        foreach (['divisi', 'up3', 'ulp'] as $level) {
            usort($menangKalah[$level]['menang'], fn($a, $b) => $b['score'] <=> $a['score']);
            usort($menangKalah[$level]['kalah'],  fn($a, $b) => $b['score'] <=> $a['score']);
        }

        // ── Sesi WIG Matrix Calculation (Latest Sesi in Month) ──
        $latestSesiWig = \App\Models\SesiWig::where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->where('tanggal_pelaksanaan', '<=', now())
            ->orderBy('minggu_ke', 'desc')
            ->first();
            
        if (!$latestSesiWig) {
            $latestSesiWig = \App\Models\SesiWig::where('bulan', $bulan)
                ->where('tahun', $tahun)
                ->orderBy('minggu_ke', 'asc')
                ->first();
        }
            
        $sesi_wigs_matrix = collect();
        $matrixTargets = [];
        $matrixRealisasi = [];
        $matrixRealisasiCount = [];
        $matrixKomitmen = [];
        $matrixTargetBulanan = [];
        $matrixDefisitBulanLalu = [];
        $rtMenangKalah = [];
        $rtBdMap = [];
        $rtRealMap = [];
        $dynamicMapData = [];
        $lms = \App\Models\MasterLm::with('satuan')->activeInMonth((int)$bulan)->get()->sortBy(function($lm) {
            preg_match('/LM-?(\d+)/i', $lm->judul_lm, $m);
            return (int)($m[1] ?? 999);
        })->values();
        $sesi_wigs_month = collect();

        // Inject capaian, total_target, total_realisasi into each LM using scoped data
        $nonSummableLmSatuans = [1, 2, 14];
        $calcLmCapaian = function($target, $realisasi, $polaritas) {
            $target = (float)$target;
            $realisasi = (float)$realisasi;
            $pol = strtolower(trim($polaritas ?? 'positif'));
            if ($pol === 'negatif' || $pol === '3') {
                if ($target == 0) return $realisasi == 0 ? 100 : 0;
                return $realisasi == 0 ? 100 : ($target / $realisasi) * 100;
            } else {
                if ($target == 0) return $realisasi > 0 ? 100 : 0;
                return ($realisasi / $target) * 100;
            }
        };
        foreach ($lms as $lm) {
            $lmTarget    = $scopedTarget[$lm->id] ?? 0;
            $lmRealisasi = $scopedRealisasi[$lm->id] ?? 0;
            $lm->total_target    = $lmTarget;
            $lm->total_realisasi = $lmRealisasi;
            $lm->capaian         = round($calcLmCapaian($lmTarget, $lmRealisasi, $lm->polaritas), 2);
        }

        if ($latestSesiWig) {
            $sesi_wigs_month = \App\Models\SesiWig::where('tahun', $tahun)
                ->where('bulan', $bulan)
                ->orderBy('minggu_ke')
                ->get();
                
            $sesi_wigs_matrix = $sesi_wigs_month;
            if ($latestSesiWig->tipe_sesi === 'Mingguan') {
                $sesi_wigs_matrix = $sesi_wigs_month->filter(function($sw) use ($latestSesiWig) {
                    return $sw->tipe_sesi === 'Mingguan' && $sw->minggu_ke > 0 && $sw->minggu_ke <= $latestSesiWig->minggu_ke;
                });
            }

            $weeksData = \App\Models\MasterPeriode::getWeekDates($tahun, $bulan);
            $weeklyCalendars = [];
            for ($i=1; $i<=5; $i++) {
                if (!empty($weeksData["target_m{$i}"])) {
                    $weeklyCalendars[$i] = $weeksData["target_m{$i}"];
                }
            }

            foreach ($sesi_wigs_matrix as $sw) {
                $isMingguan = strtolower(trim($sw->tipe_sesi)) === 'mingguan';
                $w = $sw->minggu_ke ?? 1;

                if ($isMingguan) {
                    if (isset($weeklyCalendars[$w])) {
                        $swStart = $weeklyCalendars[$w]['start'];
                        $swEnd = $weeklyCalendars[$w]['end'];
                    } else {
                        $swStart = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->addDays(($w-1)*7)->format('Y-m-d');
                        $swEnd = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->addDays(($w-1)*7 + 6)->format('Y-m-d');
                    }
                } else {
                    $swStart = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->format('Y-m-d');
                    $swEnd = \Carbon\Carbon::create($sw->tahun, $sw->bulan, 1)->endOfMonth()->format('Y-m-d');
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
            }

            if (class_exists(\App\Models\SesiWigKomitmen::class)) {
                $komitmens = \App\Models\SesiWigKomitmen::whereIn('sesi_wig_id', $sesi_wigs_month->pluck('id'))->get();
                foreach ($komitmens as $k) {
                    $matrixKomitmen[$k->lm_id][$k->unit_id][$k->sesi_wig_id] = [
                        'komitmen' => $k->komitmen,
                        'carry_over' => $k->carry_over,
                        'has_form' => true
                    ];
                }
            }
        }

        // --- Aggregation (Rollup) ULP -> UP3 -> UID ---
        $isWig4Fn = function($wigObj) {
            if (!$wigObj) return false;
            $judul = strtolower($wigObj->judul ?? '');
            $div = is_array($wigObj->divisi ?? null) ? implode(' ', $wigObj->divisi) : (string)($wigObj->divisi ?? '');
            return (bool) preg_match('/(wig\s*[-_]?\s*(4|iv)\b|frequency\s*rate|zero\s*accident|accident|k3l?\b|keselamatan)/i', $judul . ' ' . $div);
        };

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

        $nonSummableSatuans = [1, 2, 14];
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
                        $sumTarget = 0; $sumReal = 0;
                        $countUlpTarget = 0; $countUlpReal = 0;
                        
                        foreach ($ulpsOfUp3 as $ulp) {
                            $t = $matrixTargets[$lm->id][$ulp->id][$sw->id] ?? 0;
                            $r = $matrixRealisasi[$lm->id][$ulp->id][$sw->id] ?? 0;
                            if ($t > 0) { $sumTarget += $t; $countUlpTarget++; }
                            if ($r > 0) { $sumReal += $r; $countUlpReal++; }
                        }
                        
                        if ($isNonSummable) {
                            if ($isWig4Rollup || !isset($matrixTargets[$lm->id][$up3->id][$sw->id]) || $matrixTargets[$lm->id][$up3->id][$sw->id] == 0) {
                                $matrixTargets[$lm->id][$up3->id][$sw->id] = $countUlpTarget > 0 ? ($sumTarget / $countUlpTarget) : $sumTarget;
                            }
                            $matrixRealisasi[$lm->id][$up3->id][$sw->id] = $countUlpReal > 0 ? ($sumReal / $countUlpReal) : $sumReal;
                        } else {
                            if (!isset($matrixTargets[$lm->id][$up3->id][$sw->id]) || $matrixTargets[$lm->id][$up3->id][$sw->id] == 0) {
                                $matrixTargets[$lm->id][$up3->id][$sw->id] = $sumTarget;
                            }
                            if (!isset($matrixRealisasi[$lm->id][$up3->id][$sw->id]) || $matrixRealisasi[$lm->id][$up3->id][$sw->id] == 0) {
                                $matrixRealisasi[$lm->id][$up3->id][$sw->id] = $sumReal;
                            }
                        }
                    }
                }
                
                // Rollup UP3 to UID
                $sumTargetUid = 0; $sumRealUid = 0;
                $countUp3Target = 0; $countUp3Real = 0;
                $wigOfLm = $wigs->where('id', $lm->wig_id)->first();
                $isWig4 = $wigOfLm && (str_contains(strtolower($wigOfLm->judul), 'wig 4') || str_contains(strtolower($wigOfLm->judul), 'frequency rate accident'));
                $rollupUp3s = ($isWig4 && $up2dUnit) ? $up3s->concat([$up2dUnit]) : $up3s;
                foreach ($rollupUp3s as $up3) {
                    $t = $matrixTargets[$lm->id][$up3->id][$sw->id] ?? 0;
                    $r = $matrixRealisasi[$lm->id][$up3->id][$sw->id] ?? 0;
                    if ($t > 0) { $sumTargetUid += $t; $countUp3Target++; }
                    if ($r > 0) { $sumRealUid += $r; $countUp3Real++; }
                }
                
                if ($isNonSummable) {
                    $matrixTargets[$lm->id][1][$sw->id] = $countUp3Target > 0 ? ($sumTargetUid / $countUp3Target) : $sumTargetUid;
                    $matrixRealisasi[$lm->id][1][$sw->id] = $countUp3Real > 0 ? ($sumRealUid / $countUp3Real) : $sumRealUid;
                } else {
                    if (!isset($matrixTargets[$lm->id][1][$sw->id]) || $matrixTargets[$lm->id][1][$sw->id] == 0) {
                        $matrixTargets[$lm->id][1][$sw->id] = $sumTargetUid;
                    }
                    if (!isset($matrixRealisasi[$lm->id][1][$sw->id]) || $matrixRealisasi[$lm->id][1][$sw->id] == 0) {
                        $matrixRealisasi[$lm->id][1][$sw->id] = $sumRealUid;
                    }
                }
            }
        }

        // --- Calculate Target Bulanan & Carry Over (Defisit) Bulan Lalu ---
        $curMonthPeriod = MasterPeriode::getMonthlyPeriod($tahun, $bulan);
        $startCurMonth = $curMonthPeriod['start'];
        $endCurMonth = $curMonthPeriod['end'];
        $curMonthlyBdRecords = DB::table('breakdown_lms')
            ->where(function($q) use ($tahun, $bulan, $startCurMonth, $endCurMonth) {
                $q->where(function($sq) use ($tahun, $bulan) {
                    $sq->where('bulan', $bulan)
                       ->where('tahun', $tahun);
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

        // Data Bulan Lalu untuk Carry Over Bulan Lalu berdasarkan MasterPeriode operasional
        $prevBulanNum = $bulan > 1 ? $bulan - 1 : 12;
        $prevTahunNum = $bulan > 1 ? $tahun : $tahun - 1;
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

            // A. Target Bulanan & Carry Over Bulan Lalu untuk ULP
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

                // Carry Over Bulan Lalu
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

            // B. Target Bulanan & Carry Over Bulan Lalu untuk UP3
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

            // C. Target Bulanan & Carry Over Bulan Lalu untuk UID (unit 1)
            $wigOfLm = $wigs->where('id', $lm->wig_id)->first();
            $isWig4 = $wigOfLm && (str_contains(strtolower($wigOfLm->judul), 'wig 4') || str_contains(strtolower($wigOfLm->judul), 'frequency rate accident') || str_contains(strtolower($wigOfLm->judul), 'peningkatan kepuasan pelanggan'));
            $rollupUp3s = ($isWig4 && $up2dUnit) ? $up3s->concat([$up2dUnit]) : $up3s;

            if (isset($curMonthlyBdMap[$lm->id][1]) && $curMonthlyBdMap[$lm->id][1] > 0) {
                $matrixTargetBulanan[$lm->id][1] = $curMonthlyBdMap[$lm->id][1];
            } else {
                $sumTUid = 0; $cntTUid = 0;
                foreach ($rollupUp3s as $up3) {
                    $tVal = $matrixTargetBulanan[$lm->id][$up3->id] ?? 0;
                    if ($tVal > 0) { $sumTUid += $tVal; $cntTUid++; }
                }
                $matrixTargetBulanan[$lm->id][1] = $isNonSummable ? ($cntTUid > 0 ? $sumTUid / $cntTUid : 0) : round($sumTUid, 2);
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

        $targetQuery = DB::table('breakdown_lms')
            ->where('bulan', $bulan)
            ->where('tahun', $tahun)
            ->whereRaw('DATEDIFF(periode_end, periode_start) >= 20')
            ->select('lm_id', 'unit_id', DB::raw('SUM(angka_target) as target'))
            ->groupBy('lm_id', 'unit_id')
            ->get();
        $rtBdMap = [];
        foreach ($targetQuery as $t) {
            $rtBdMap[$t->unit_id][$t->lm_id] = (float) $t->target;
        }

        // Calculate Menang Kalah for latest sesi (or end of month if no sesi)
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
        $rtRealQuery = \Illuminate\Support\Facades\DB::table('realisasis')
            ->whereMonth('tanggal_input', $bulan)
            ->whereYear('tanggal_input', $tahun);
        // Determine the session ID to use for Menang Kalah and Map (either latest sesi wig or dummy)
        $sid = $latestSesiWig ? $latestSesiWig->id : 'dummy';
        if (!$latestSesiWig) {
            $dummySw = new \stdClass();
            $dummySw->id = 'dummy';
            $dummySw->minggu_ke = '0';
            $sesi_wigs_matrix->push($dummySw);

            $targetQuery = \Illuminate\Support\Facades\DB::table('breakdown_lms')
                ->where('bulan', $bulan)
                ->where('tahun', $tahun)
                ->whereRaw('DATEDIFF(periode_end, periode_start) >= 20')
                ->select('lm_id', 'unit_id', \Illuminate\Support\Facades\DB::raw('SUM(angka_target) as target'))
                ->groupBy('lm_id', 'unit_id')
                ->get();
            foreach ($targetQuery as $t) {
                $matrixTargets[$t->lm_id][$t->unit_id]['dummy'] = (float) $t->target;
            }

            $realQuery = \Illuminate\Support\Facades\DB::table('realisasis')
                ->whereMonth('tanggal_input', $bulan)
                ->whereYear('tanggal_input', $tahun)
                ->select('lm_id', 'unit_id', \Illuminate\Support\Facades\DB::raw('SUM(angka_realisasi) as realisasi'))
                ->groupBy('lm_id', 'unit_id')
                ->get();
            foreach ($realQuery as $r) {
                $matrixRealisasi[$r->lm_id][$r->unit_id]['dummy'] = (float) $r->realisasi;
            }
        }

        $matrixTargetPlusCO = [];
        $wig4TargetEqualsCo = (bool) \Illuminate\Support\Facades\Cache::get('wig4_target_awal_equals_co', false);
        foreach ($lms as $lm) {
            $isPercent = (($lm->satuan_id ?? null) == 1) || (trim($lm->satuan->name ?? '') === '%');
            $isPolaritasNegatif = strtolower(trim($lm->polaritas ?? 'positif')) === 'negatif' || ($lm->polaritas === '3');
            $isNonSummable = $lm->isAverage();

            $wigOfLm = $wigs->where('id', $lm->wig_id)->first() ?? ($lm->wig ?? null);
            $wigJudul = strtolower($wigOfLm->judul ?? '');
            $wigId = (int)($wigOfLm->id ?? $lm->wig_id ?? 0);
            $wigDiv = is_array($wigOfLm->divisi ?? null) ? implode(' ', $wigOfLm->divisi) : (string)($wigOfLm->divisi ?? '');
            $isWig1 = ($wigId === 1) || preg_match('/(wig\s*[-_]?\s*(1|i)\b|penjualan)/i', $wigJudul);
            $isWig2 = ($wigId === 2) || preg_match('/(wig\s*[-_]?\s*(2|ii)\b|piutang)/i', $wigJudul);
            $isWig4Lm = $isWig4Fn($wigOfLm);
            preg_match('/LM-?\s*(\d+)/i', $lm->judul_lm ?? '', $m);
            $lmNum = isset($m[1]) ? (int)$m[1] : 0;
            $isRoundUpCo = $isWig1 && ($lmNum === 3);
            $isSpecifiedDecimal = ($isWig1 && in_array($lmNum, [1, 2])) || ($isWig2 && $lmNum === 1) || ($isWig4Lm && $lmNum === 3);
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

            $calcUnitSeries = function($unitId) use ($lm, $sesi_wigs_matrix, $matrixTargets, $matrixRealisasi, $matrixTargetBulanan, $matrixDefisitBulanLalu, $isPercent, $isPolaritasNegatif, $isDecimalLm, $isWig4Lm, $wig4TargetEqualsCo, $isRoundUpCo, &$matrixTargetPlusCO) {
                $runningCO = 0;
                $kumReal = 0;
                $prevT = 0;
                $targetBulananUnit = $matrixTargetBulanan[$lm->id][$unitId] ?? 0;
                $defisitBulanLaluUnit = $matrixDefisitBulanLalu[$lm->id][$unitId] ?? 0;
                foreach ($sesi_wigs_matrix->values() as $swIdx => $sw) {
                    $tRaw = (float)($matrixTargets[$lm->id][$unitId][$sw->id] ?? 0);
                    $t = $isRoundUpCo ? (int)ceil(round($tRaw, 2)) : $tRaw;
                    $r = (float)($matrixRealisasi[$lm->id][$unitId][$sw->id] ?? 0);
                    if ($isPercent || $isPolaritasNegatif || ($wig4TargetEqualsCo && $isWig4Lm)) {
                        $tPlusCO = $t;
                        $runningCO = 0;
                    } else {
                        if ($swIdx === 0) {
                            $tPlusCO = round($t + $defisitBulanLaluUnit, 2);
                        } else {
                            if ($targetBulananUnit > 0 && $kumReal >= $targetBulananUnit) {
                                $baseTarget = $t > 0 ? $t : $prevT;
                                $tPlusCO = ($isDecimalLm || ($baseTarget != round($baseTarget)))
                                    ? ($baseTarget > 0 ? max(0.01, round($baseTarget * 0.10, 2)) : 0)
                                    : ($baseTarget > 0 ? max(1, (int)ceil($baseTarget * 0.10)) : 0);
                            } else {
                                $tPlusCO = max($t, round($t + $runningCO, 2));
                            }
                        }
                        if ($isRoundUpCo) {
                            $tPlusCO = (int)ceil(round($tPlusCO, 2));
                        }
                        $coVal = round($tPlusCO - $r, 2);
                        $runningCO = $isRoundUpCo ? (int)ceil($coVal) : $coVal;
                    }
                    if ($t > 0) $prevT = $t;
                    $kumReal += $r;
                    $matrixTargetPlusCO[$lm->id][$unitId][$sw->id] = $tPlusCO;
                }
            };

            foreach ($allUlps as $ulp) {
                $calcUnitSeries($ulp->id);
            }

            $isWig4 = $wigOfLm && (str_contains(strtolower($wigOfLm->judul), 'wig 4') || str_contains(strtolower($wigOfLm->judul), 'frequency rate accident'));
            $lmUp3s = ($isWig4 && $up2dUnit) ? $up3s->concat([$up2dUnit]) : $up3s;

            foreach ($lmUp3s as $up3) {
                $ulpsOfUp3 = $allUlps->where('parent_id', $up3->id);
                $hasUlpTargets = false;
                foreach ($ulpsOfUp3 as $u) {
                    foreach ($sesi_wigs_matrix as $sw) {
                        if (($matrixTargets[$lm->id][$u->id][$sw->id] ?? 0) > 0) {
                            $hasUlpTargets = true;
                            break 2;
                        }
                    }
                }
                $useUp3DirectSeries = (!$isWig4Lm && !empty($up3HasDirectTargets[$lm->id][$up3->id]));
                if ($ulpsOfUp3->isNotEmpty() && $hasUlpTargets && !$useUp3DirectSeries) {
                    foreach ($sesi_wigs_matrix as $sw) {
                        $sumT = 0; $cntT = 0;
                        foreach ($ulpsOfUp3 as $u) {
                            $tVal = $matrixTargetPlusCO[$lm->id][$u->id][$sw->id] ?? 0;
                            $sumT += $tVal;
                            if ($tVal > 0) $cntT++;
                        }
                        $matrixTargetPlusCO[$lm->id][$up3->id][$sw->id] = $isNonSummable ? ($cntT > 0 ? round($sumT / $cntT, 2) : 0) : ($isRoundUpCo ? (int)ceil(round($sumT, 2)) : round($sumT, 2));
                    }
                } else {
                    $calcUnitSeries($up3->id);
                }
            }

            foreach ($sesi_wigs_matrix as $sw) {
                $sumT = 0; $cntT = 0;
                foreach ($lmUp3s as $up3) {
                    $tVal = $matrixTargetPlusCO[$lm->id][$up3->id][$sw->id] ?? 0;
                    $sumT += $tVal;
                    if ($tVal > 0) $cntT++;
                }
                $matrixTargetPlusCO[$lm->id][1][$sw->id] = $isNonSummable ? ($cntT > 0 ? round($sumT / $cntT, 2) : 0) : ($isRoundUpCo ? (int)ceil(round($sumT, 2)) : round($sumT, 2));
            }
        }

        foreach ($lms as $lm) {
            $rtMenangKalah[$lm->id] = ['divisi' => ['menang' => [], 'kalah' => []], 'up3' => ['menang' => [], 'kalah' => []], 'ulp' => ['menang' => [], 'kalah' => []]];

            $wig = $wigs->where('id', $lm->wig_id)->first();
            if ($wig) {
                $divs = is_array($wig->divisi) ? $wig->divisi : json_decode($wig->divisi, true);
                $divs = is_array($divs) ? $divs : [$wig->divisi ?? 'Lainnya'];
                
                $target = $matrixTargetPlusCO[$lm->id][1][$sid] ?? ($matrixTargets[$lm->id][1][$sid] ?? 0);
                $realisasi = $matrixRealisasi[$lm->id][1][$sid] ?? 0;
                if ($target > 0 || ($target == 0 && $realisasi == 0 && strtolower(trim($lm->polaritas ?? 'positif')) === 'negatif') || $realisasi > 0) {
                    $pct = $calcCapaian($target, $realisasi, $lm->polaritas ?? 'positif');
                    foreach ($divs as $name) {
                        $rtMenangKalah[$lm->id]['divisi'][$pct >= 100 ? 'menang' : 'kalah'][] = ['name' => $name, 'score' => round($pct, 1)];
                    }
                }
            }

            $wigOfLm = $wigs->where('id', $lm->wig_id)->first();
            $isWig4 = $wigOfLm && (str_contains(strtolower($wigOfLm->judul), 'wig 4') || str_contains(strtolower($wigOfLm->judul), 'frequency rate accident'));
            $lmUp3s = ($isWig4 && $up2dUnit) ? $up3s->concat([$up2dUnit]) : $up3s;

            foreach ($lmUp3s as $up3) {
                $target = $matrixTargetPlusCO[$lm->id][$up3->id][$sid] ?? ($matrixTargets[$lm->id][$up3->id][$sid] ?? 0);
                $sum = $matrixRealisasi[$lm->id][$up3->id][$sid] ?? 0;
                $pct = $calcCapaian($target, $sum, $lm->polaritas ?? 'positif');
                if ($pct !== null) {
                    $rtMenangKalah[$lm->id]['up3'][$pct >= 100 ? 'menang' : 'kalah'][] = ['name' => $up3->name, 'score' => round($pct, 1)];
                }
            }

            foreach ($ulps as $ulp) {
                $target = $matrixTargetPlusCO[$lm->id][$ulp->id][$sid] ?? ($matrixTargets[$lm->id][$ulp->id][$sid] ?? 0);
                $sum = $matrixRealisasi[$lm->id][$ulp->id][$sid] ?? 0;
                $pct = $calcCapaian($target, $sum, $lm->polaritas ?? 'positif');
                if ($pct !== null) {
                    $rtMenangKalah[$lm->id]['ulp'][$pct >= 100 ? 'menang' : 'kalah'][] = ['name' => $ulp->name, 'score' => round($pct, 1)];
                }
            }

            foreach (['divisi', 'up3', 'ulp'] as $level) {
                usort($rtMenangKalah[$lm->id][$level]['menang'], fn($a, $b) => $b['score'] <=> $a['score']);
                usort($rtMenangKalah[$lm->id][$level]['kalah'],  fn($a, $b) => $b['score'] <=> $a['score']);
            }
        }
        
        // Generate Map Data specifically by LM for the dashboard
        $dynamicMapData = [];
        foreach ($lms as $lm) {
            $dynamicMapData[$lm->id] = ['up3' => [], 'ulp' => []];
            
            // ULP Map Data
            foreach ($allUlps->filter(fn($u) => $u->latitude && $u->longitude) as $ulp) {
                $target = $matrixTargets[$lm->id][$ulp->id][$sid] ?? 0;
                $sum = $matrixRealisasi[$lm->id][$ulp->id][$sid] ?? 0;
                $pct = $calcCapaian($target, $sum, $lm->polaritas ?? 'positif');
                
                $komitmenVal = '';
                if ($latestSesiWig) {
                    $komitmenData = $matrixKomitmen[$lm->id][$ulp->id][$latestSesiWig->id] ?? ['komitmen' => ''];
                    $komitmenVal = $komitmenData['komitmen'];
                }
                
                $dynamicMapData[$lm->id]['ulp'][] = [
                    'id' => $ulp->id,
                    'name' => $ulp->name,
                    'lat' => $ulp->latitude,
                    'lng' => $ulp->longitude,
                    'progress' => $pct !== null ? round($pct, 1) : 0,
                    'komitmen' => $komitmenVal,
                    'realisasi' => $sum
                ];
            }
            
            // UP3 Map Data
            $mapUp3s = ($isWig4 && $up2dUnit) ? $up3s->concat([$up2dUnit]) : $up3s;
            foreach ($mapUp3s->filter(fn($u) => $u->latitude && $u->longitude) as $up3) {
                $target = $matrixTargets[$lm->id][$up3->id][$sid] ?? 0;
                $sum = $matrixRealisasi[$lm->id][$up3->id][$sid] ?? 0;
                $pct = $calcCapaian($target, $sum, $lm->polaritas ?? 'positif');
                
                $komitmenVal = '';
                if ($latestSesiWig) {
                    $komitmenData = $matrixKomitmen[$lm->id][$up3->id][$latestSesiWig->id] ?? ['komitmen' => ''];
                    $komitmenVal = $komitmenData['komitmen'];
                }
                
                $dynamicMapData[$lm->id]['up3'][] = [
                    'id' => $up3->id,
                    'name' => $up3->name,
                    'lat' => $up3->latitude,
                    'lng' => $up3->longitude,
                    'progress' => $pct !== null ? round($pct, 1) : 0,
                    'komitmen' => $komitmenVal,
                    'realisasi' => $sum
                ];
            }
        }

        $targetBulan = $bulan;
        $prevBulan = $bulan > 1 ? $bulan - 1 : 12;
        $formatLmValue = function($value, $satuan) {
            if ($value === null || $value === '') return '-';
            $formatted = number_format((float)$value, 2, ",", ".");
            $formatted = rtrim(rtrim($formatted, '0'), ',');
            if ($formatted === '') $formatted = '0';
            if (trim($satuan) === '%') {
                return $formatted . '%';
            }
            return $formatted;
        };

        $prevTahun = $bulan > 1 ? $tahun : $tahun - 1;
        $wigUnitData = [];
        $filteredUp3sByWig = [];
        $namaBulanTarget = ['januari','februari','maret','april','mei','juni','juli','agustus','september','oktober','november','desember'][$targetBulan - 1];
        $namaBulanPrev = ['januari','februari','maret','april','mei','juni','juli','agustus','september','oktober','november','desember'][$prevBulan - 1];
        $colBln = 'target_' . substr($namaBulanTarget, 0, 3);
        $colPrevBln = 'target_' . substr($namaBulanPrev, 0, 3);
        // Pre-fetch UID unit IDs once
        $uidUnits = \App\Models\MasterUnit::where('type', 'UID')->pluck('id')->toArray();
        $uidUnitId = !empty($uidUnits) ? $uidUnits[0] : 1;

        foreach ($wigs as $wig) {
            $isWig4 = str_contains(strtolower($wig->judul), 'wig 4') || str_contains(strtolower($wig->judul), 'frequency rate accident');
            $currentUp3List = ($isWig4 && $up2dUnit) ? $up3s->concat([$up2dUnit]) : $up3s;
            $currentUp3List = $currentUp3List->sortBy(function($u) {
                $type = strtoupper(trim($u->type ?? ''));
                if ($type === 'UP2D') return 'z_' . strtolower($u->name);
                return 'a_' . strtolower($u->name);
            })->values();
            $filteredUp3sByWig[$wig->id] = $currentUp3List;
            
            $prevTarget = \Illuminate\Support\Facades\DB::table('breakdown_wigs')
                ->where('wig_id', $wig->id)->where('tahun', $prevTahun)->where('unit_id', $uidUnitId)->sum($colPrevBln);
            
            $satuanAvgIds = [1, 2, 14];
            $isAvg = in_array($wig->satuan_id, $satuanAvgIds);

            $realQueryPrev = DB::table('realisasi_wigs')
                ->where('wig_id', $wig->id)
                ->where('tahun', $prevTahun);
            if ($periodeWig === 'bulanan') {
                $realQueryPrev->where('bulan', $prevBulan);
            } else {
                $realQueryPrev->where('bulan', '<=', $prevBulan);
            }

            $hasUidPrev = (clone $realQueryPrev)->where('unit_id', $uidUnitId)->exists();
            if ($hasUidPrev) {
                $uidQueryP = (clone $realQueryPrev)->where('unit_id', $uidUnitId);
                $prevRealisasi = $isAvg ? (float) $uidQueryP->avg('angka_realisasi') : (float) $uidQueryP->sum('angka_realisasi');
            } else {
                $up3QueryP = (clone $realQueryPrev)->where('unit_id', '!=', $uidUnitId);
                $prevRealisasi = $isAvg ? (float) $up3QueryP->avg('angka_realisasi') : (float) $up3QueryP->sum('angka_realisasi');
            }
            
            $wig->total_target_prev = $prevTarget;
            $wig->total_realisasi_prev = $prevRealisasi;
            $wigPrevHasReal = (clone $realQueryPrev)->exists();
            $wigPol = strtolower(trim($wig->polaritas ?? 'positif'));
            $isWigNeg = ($wigPol === 'negatif' || $wigPol === '3');
            if ($isWigNeg && round((float)$prevTarget, 2) <= 0 && round((float)$prevRealisasi, 2) <= 0) {
                $wig->capaian_prev = $wigPrevHasReal ? 100.0 : 0.0;
            } else {
                $wig->capaian_prev = round($calcCapaian($prevTarget, $prevRealisasi, $wig->polaritas) ?? 0, 2);
            }
            
            $wp = collect($wigProgresses)->firstWhere('id', $wig->id);
            $wig->total_target = $wp['angka_target'] ?? 0;
            $wig->total_realisasi = $wp['angka_realisasi'] ?? 0;
            $wig->capaian = $wp['progress'] ?? 0;
            $wig->trend_capaian = $trendData[$wig->id] ?? [];
            
            $proyeksi = \App\Models\ProyeksiWig::where('wig_id', $wig->id)->latest()->first();
            $wig->proyeksi_realisasi = $proyeksi ? (float)$proyeksi->angka_proyeksi : null;
            $wig->proyeksi_capaian = $proyeksi ? (float)$proyeksi->capaian_persen : null;
            $wig->proyeksi_catatan = $proyeksi ? $proyeksi->catatan : '';
            
            $wigUnitData[$wig->id] = [];
            foreach ($currentUp3List as $up3) {
                $curT = \Illuminate\Support\Facades\DB::table('breakdown_wigs')
                    ->where('wig_id', $wig->id)->where('tahun', $tahun)->where('unit_id', $up3->id)->sum($colBln);
                $curRQ = \App\Models\RealisasiWig::where('wig_id', $wig->id)
                    ->where('tahun', $tahun)->where('bulan', $targetBulan)->where('unit_id', $up3->id);
                $curHasR = (clone $curRQ)->exists();
                $curR = $curRQ->sum('angka_realisasi') ?? 0;
                $curPct = ($isWigNeg && round((float)$curT, 2) <= 0 && round((float)$curR, 2) <= 0)
                    ? ($curHasR ? 100.0 : 0.0)
                    : $calcCapaian($curT, $curR, $wig->polaritas);
                
                $prevT = \Illuminate\Support\Facades\DB::table('breakdown_wigs')
                    ->where('wig_id', $wig->id)->where('tahun', $prevTahun)->where('unit_id', $up3->id)->sum($colPrevBln);
                $prevRQ = \App\Models\RealisasiWig::where('wig_id', $wig->id)
                    ->where('tahun', $prevTahun)->where('bulan', $prevBulan)->where('unit_id', $up3->id);
                $prevHasR = (clone $prevRQ)->exists();
                $prevR = $prevRQ->sum('angka_realisasi') ?? 0;
                $prevPct = ($isWigNeg && round((float)$prevT, 2) <= 0 && round((float)$prevR, 2) <= 0)
                    ? ($prevHasR ? 100.0 : 0.0)
                    : $calcCapaian($prevT, $prevR, $wig->polaritas);
                
                $wigUnitData[$wig->id][$up3->id] = [
                    'cur' => ['t' => $curT, 'r' => $curR, 'pct' => round($curPct ?? 0, 2)],
                    'prev' => ['t' => $prevT, 'r' => $prevR, 'pct' => round($prevPct ?? 0, 2)]
                ];
            }
        }

        return view('dashboard.index', compact(
            'totalWigs', 'totalLms', 'totalRealisasis',
            'wigProgresses', 'mapData', 'dynamicMapData', 'divisions', 'selectedDivisi',
            'up3s', 'ulps', 'allUlps', 'selectedUp3', 'selectedUlp',
            'leaderboard', 'leaderboardUp3', 'menangKalah', 'bulan', 'tahun', 'trendData',
            'wigs', 'latestSesiWig', 'sesi_wigs_month', 'sesi_wigs_matrix', 'matrixTargets', 'matrixRealisasi', 'matrixKomitmen', 'rtMenangKalah', 'periodeWig',
            'rtBdMap', 'rtRealMap', 'targetBulan', 'prevBulan', 'calcCapaian', 'formatLmValue', 'wigUnitData', 'filteredUp3sByWig', 'namaBulanTarget', 'namaBulanPrev', 'lms',
            'matrixTargetBulanan', 'matrixDefisitBulanLalu', 'matrixTargetPlusCO'
        ));
    }
}
