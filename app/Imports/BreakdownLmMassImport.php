<?php

namespace App\Imports;

use App\Models\MasterLm;
use App\Models\MasterUnit;
use App\Models\BreakdownLm;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class BreakdownLmMassImport implements ToCollection, WithCalculatedFormulas
{
    protected $bulan;
    protected $tahun;

    public function __construct($bulan, $tahun)
    {
        $this->bulan = $bulan;
        $this->tahun = $tahun;
    }

    private function parseNumber($val) {
        if ($val === null || $val === "") return null;
        $valStr = (string)$val;
        $isPercent = str_contains($valStr, '%');
        $valClean = str_replace([",", "%"], "", $valStr);
        $floatVal = floatval($valClean);
        return $floatVal;
    }

    public function collection(Collection $rows)
    {
        DB::beginTransaction();
        try {
            $carbonStart = \Carbon\Carbon::create($this->tahun, $this->bulan, 1);
            $carbonEnd = $carbonStart->copy()->endOfMonth();
            $masterWeeks = \App\Models\MasterPeriode::getWeekDates($this->tahun, $this->bulan);

            $startBulan = $masterWeeks['target_m1'] ? $masterWeeks['target_m1']['start'] : $carbonStart->format('Y-m-d');
            $endWeek = isset($masterWeeks['target_m5']) && $masterWeeks['target_m5'] ? 'target_m5' : 'target_m4';
            $endBulan = $masterWeeks[$endWeek] ? $masterWeeks[$endWeek]['end'] : $carbonEnd->format('Y-m-d');

            $weeks = [
                "bulanan" => ["start" => $startBulan, "end" => $endBulan],
            ];
            if ($masterWeeks['target_m1']) $weeks["minggu_1"] = $masterWeeks['target_m1'];
            if ($masterWeeks['target_m2']) $weeks["minggu_2"] = $masterWeeks['target_m2'];
            if ($masterWeeks['target_m3']) $weeks["minggu_3"] = $masterWeeks['target_m3'];
            if ($masterWeeks['target_m4']) $weeks["minggu_4"] = $masterWeeks['target_m4'];
            if ($masterWeeks['target_m5']) $weeks["minggu_5"] = $masterWeeks['target_m5'];

            $lastJudulLm = null;
            $lastNoWig = null;
            $headerRowFound = false;
            $colMap = [];
            $skippedRows = [];

            foreach ($rows as $row) {
                if (!$headerRowFound) {
                    foreach ($row as $index => $val) {
                        $v = strtolower(trim((string)$val));
                        if (str_contains($v, "indikator") || str_contains($v, "judul_lm") || str_contains($v, "judul lm")) $colMap["judul_lm"] = $index;
                        if (str_contains($v, "unit")) $colMap["unit"] = $index;
                        if (str_contains($v, "no_wig") || (str_contains($v, "wig") && !str_contains($v, "judul"))) $colMap["no_wig"] = $index;
                        if (str_contains($v, "no") && strlen($v) <= 5 && !isset($colMap["no_wig"])) $colMap["no_wig"] = $index;
                        
                        if (str_contains($v, "target")) {
                            if (str_contains($v, "bulanan")) $colMap["bulanan"] = $index;
                            if (str_contains($v, "minggu_1") || str_contains($v, "minggu 1") || str_contains($v, "minggu i") || str_contains($v, "minggu-1")) $colMap["minggu_1"] = $index;
                            if (str_contains($v, "minggu_2") || str_contains($v, "minggu 2") || str_contains($v, "minggu ii") || str_contains($v, "minggu-2")) $colMap["minggu_2"] = $index;
                            if (str_contains($v, "minggu_3") || str_contains($v, "minggu 3") || str_contains($v, "minggu iii") || str_contains($v, "minggu-3")) $colMap["minggu_3"] = $index;
                            if (str_contains($v, "minggu_4") || str_contains($v, "minggu 4") || str_contains($v, "minggu iv") || str_contains($v, "minggu-4")) $colMap["minggu_4"] = $index;
                            if (str_contains($v, "minggu_5") || str_contains($v, "minggu 5") || str_contains($v, "minggu v") || str_contains($v, "minggu-5")) $colMap["minggu_5"] = $index;
                        }
                    }
                    if (isset($colMap["judul_lm"]) && isset($colMap["unit"])) {
                        $headerRowFound = true;
                        \Illuminate\Support\Facades\Log::info("Header row found! colMap: " . json_encode($colMap));
                    }
                    continue;
                }

                // Detect if this row is a WIG section header
                $possibleWigHeader = null;
                foreach ($row as $val) {
                    $v = strtolower(trim((string)$val));
                    if (str_contains($v, "wig") && (str_contains($v, "1") || str_contains($v, "2") || str_contains($v, "3") || str_contains($v, "4") || str_contains($v, "5"))) {
                        $possibleWigHeader = $val;
                        break;
                    }
                }
                
                if ($possibleWigHeader) {
                    $wigMatch = \App\Models\MasterWig::where("judul", "like", trim($possibleWigHeader) . "%")->orWhere("judul", "like", "%" . trim($possibleWigHeader) . "%")->first();
                    if ($wigMatch) {
                        $lastNoWig = $wigMatch->id;
                    }
                }

                $valJudul = isset($colMap["judul_lm"]) ? $row[$colMap["judul_lm"]] : null;
                $valUnit = isset($colMap["unit"]) ? $row[$colMap["unit"]] : null;
                $valNoWig = isset($colMap["no_wig"]) ? $row[$colMap["no_wig"]] : null;

                $judulLm = ($valJudul !== null && trim($valJudul) !== "") ? $valJudul : $lastJudulLm;
                $namaUnit = $valUnit;
                
                // Determine the WIG for this row
                if ($valNoWig !== null && trim($valNoWig) !== "") {
                    $noWig = $valNoWig;
                } else {
                    $noWig = $lastNoWig;
                }
                
                $targets = [
                    "bulanan" => isset($colMap["bulanan"]) ? $this->parseNumber($row[$colMap["bulanan"]]) : null,
                    "minggu_1" => isset($colMap["minggu_1"]) ? $this->parseNumber($row[$colMap["minggu_1"]]) : null,
                    "minggu_2" => isset($colMap["minggu_2"]) ? $this->parseNumber($row[$colMap["minggu_2"]]) : null,
                    "minggu_3" => isset($colMap["minggu_3"]) ? $this->parseNumber($row[$colMap["minggu_3"]]) : null,
                    "minggu_4" => isset($colMap["minggu_4"]) ? $this->parseNumber($row[$colMap["minggu_4"]]) : null,
                    "minggu_5" => isset($colMap["minggu_5"]) ? $this->parseNumber($row[$colMap["minggu_5"]]) : null,
                ];

                \Illuminate\Support\Facades\Log::info("Parsed data for $namaUnit: raw_bulanan=" . (isset($colMap["bulanan"]) ? $row[$colMap["bulanan"]] : 'null') . ", parsed=" . $targets["bulanan"]);

                if (!$judulLm || !$namaUnit) {
                    continue; 
                }

                $wig = null;
                if ($noWig) {
                    $wig = $this->findMatchingWig($noWig);
                }

                $lm = $this->findMatchingLm($judulLm, $wig);
                if (!$lm && $wig) {
                    // Fallback search across all WIGs if not matched in specific WIG
                    $lm = $this->findMatchingLm($judulLm, null);
                }

                if (!$lm) {
                    $skippedRows[] = trim($judulLm);
                    \Illuminate\Support\Facades\Log::warning("Skipped row because LM not found: " . trim($judulLm));
                    continue;
                }

                $cleanUnit = str_replace(' ', '', strtolower(trim($namaUnit)));
                if (str_contains($cleanUnit, "uidjabar") || str_contains($cleanUnit, "uidjawabarat")) {
                    $unit = MasterUnit::where("type", "UID")->first();
                } else {
                    $cleanUnit = trim($namaUnit);
                    
                    // 1. Coba cari nama persis
                    $unit = MasterUnit::where("name", $cleanUnit)->first();
                    
                    // 2. Coba cari dengan prefix UP3
                    if (!$unit) {
                        $unit = MasterUnit::where("name", "UP3 " . ucwords(strtolower($cleanUnit)))->first();
                    }
                    
                    // 3. Coba cari dengan prefix ULP
                    if (!$unit) {
                        $unit = MasterUnit::where("name", "ULP " . ucwords(strtolower($cleanUnit)))->first();
                    }
                    
                    // 4. Fallback dengan LIKE
                    if (!$unit) {
                        $unit = MasterUnit::where("name", "like", "%" . $cleanUnit . "%")->first();
                    }
                    
                    // 5. Fallback tanpa UP3/ULP
                    if (!$unit) {
                        $shortName = trim(str_ireplace(['UP3', 'ULP'], '', $cleanUnit));
                        $unit = MasterUnit::where("name", "like", "%" . $shortName . "%")->first();
                    }
                }
                
                if (!$unit) {
                    $skippedRows[] = trim($judulLm) . " (Unit tidak ditemukan: $namaUnit)";
                    continue;
                }

                foreach ($targets as $tipe => $angka) {
                    if ($angka !== null && $angka !== "" && isset($weeks[$tipe])) {
                        $startDate = $weeks[$tipe]["start"];
                        $endDate = $weeks[$tipe]["end"];

                        // Normalisasi persentase: Jika satuan LM adalah % (satuan_id = 1)
                        // dan angka bernilai <= 1.0 (misalnya 1 atau 1.0 yang dihasilkan dari sel Excel berformat Percentage '100%', atau 0.9 untuk 90%),
                        // maka kalikan 100 agar menjadi skala persentase 0 - 100.
                        if ((int)$lm->satuan_id === 1 && $angka > 0 && $angka <= 1.0) {
                            $angka = round($angka * 100, 2);
                        } else {
                            $angka = round((float)$angka, 2);
                        }

                        BreakdownLm::updateOrCreate(
                            [
                                "lm_id" => $lm->id,
                                "unit_id" => $unit->id,
                                "periode_start" => $startDate,
                                "periode_end" => $endDate
                            ],
                            [
                                "angka_target" => $angka,
                                "satuan_id" => $lm->satuan_id,
                                "bulan" => $this->bulan,
                                "tahun" => $this->tahun,
                                "is_approved" => true,
                            ]
                        );
                    }
                }

                $lastJudulLm = $judulLm;
                $lastNoWig = $noWig;
            }

            if (count($skippedRows) > 0) {
                $uniqueSkipped = array_unique($skippedRows);
                session()->flash('warning_skipped', "Beberapa data dilewati (Unit/LM tidak ditemukan): " . implode(", ", $uniqueSkipped));
            }

            // Auto-accumulate UP3 targets for WIG 4 (K3L)
            $wig4s = \App\Models\MasterWig::where(function($q) {
                $q->where('judul', 'like', '%WIG 4%')
                  ->orWhere('judul', 'like', '%WIG-4%')
                  ->orWhere('judul', 'like', '%FREQUENCY RATE%')
                  ->orWhere('judul', 'like', '%ZERO ACCIDENT%')
                  ->orWhere('divisi', 'like', '%K3L%')
                  ->orWhere('divisi', 'like', '%KESELAMATAN%');
            })->pluck('id');
            $lm4s = \App\Models\MasterLm::whereIn('wig_id', $wig4s)
                ->activeInMonth($this->bulan)
                ->pluck('id');
            
            if ($lm4s->isNotEmpty()) {
                $ulpBreakdowns = \App\Models\BreakdownLm::whereIn('lm_id', $lm4s)
                    ->where('bulan', $this->bulan)
                    ->where('tahun', $this->tahun)
                    ->whereHas('unit', function($q) {
                        $q->where('type', 'ULP');
                    })
                    ->with('unit')
                    ->get();
                    
                $up3Accumulations = [];
                foreach ($ulpBreakdowns as $b) {
                    if ($b->unit && $b->unit->parent_id) {
                        $key = $b->lm_id . '_' . $b->unit->parent_id . '_' . $b->periode_start . '_' . $b->periode_end;
                        if (!isset($up3Accumulations[$key])) {
                            $up3Accumulations[$key] = [
                                'lm_id' => $b->lm_id,
                                'unit_id' => $b->unit->parent_id,
                                'periode_start' => $b->periode_start,
                                'periode_end' => $b->periode_end,
                                'angka_target' => 0,
                                'satuan_id' => $b->satuan_id,
                                'bulan' => $b->bulan,
                                'tahun' => $b->tahun,
                                'count' => 0,
                            ];
                        }
                        $up3Accumulations[$key]['angka_target'] += $b->angka_target;
                        $up3Accumulations[$key]['count'] += 1;
                    }
                }
                
                $uidAccumulations = [];
                $uidUnit = \App\Models\MasterUnit::where('type', 'UID')->first();

                foreach ($up3Accumulations as $data) {
                    $finalTarget = round((float)$data['angka_target'], 2);
                    if (in_array((int)$data['satuan_id'], [1, 2, 14]) && $data['count'] > 0) {
                        $finalTarget = round($finalTarget / $data['count'], 2);
                    }
                    
                    \App\Models\BreakdownLm::updateOrCreate([
                        'lm_id' => $data['lm_id'],
                        'unit_id' => $data['unit_id'],
                        'periode_start' => $data['periode_start'],
                        'periode_end' => $data['periode_end'],
                    ], [
                        'angka_target' => $finalTarget,
                        'satuan_id' => $data['satuan_id'],
                        'bulan' => $data['bulan'],
                        'tahun' => $data['tahun'],
                        'is_approved' => true,
                    ]);

                    if ($uidUnit) {
                        $key = $data['lm_id'] . '_' . $data['periode_start'] . '_' . $data['periode_end'];
                        if (!isset($uidAccumulations[$key])) {
                            $uidAccumulations[$key] = [
                                'lm_id' => $data['lm_id'],
                                'unit_id' => $uidUnit->id,
                                'periode_start' => $data['periode_start'],
                                'periode_end' => $data['periode_end'],
                                'angka_target' => 0,
                                'satuan_id' => $data['satuan_id'],
                                'bulan' => $data['bulan'],
                                'tahun' => $data['tahun'],
                                'count' => 0,
                            ];
                        }
                        $uidAccumulations[$key]['angka_target'] += $finalTarget;
                        $uidAccumulations[$key]['count'] += 1;
                    }
                }

                if ($uidUnit) {
                    foreach ($uidAccumulations as $uidData) {
                        $finalUidTarget = round((float)$uidData['angka_target'], 2);
                        if (in_array((int)$uidData['satuan_id'], [1, 2, 14]) && $uidData['count'] > 0) {
                            $finalUidTarget = round($finalUidTarget / $uidData['count'], 2);
                        }
                        
                        \App\Models\BreakdownLm::updateOrCreate([
                            'lm_id' => $uidData['lm_id'],
                            'unit_id' => $uidData['unit_id'],
                            'periode_start' => $uidData['periode_start'],
                            'periode_end' => $uidData['periode_end'],
                        ], [
                            'angka_target' => $finalUidTarget,
                            'satuan_id' => $uidData['satuan_id'],
                            'bulan' => $uidData['bulan'],
                            'tahun' => $uidData['tahun'],
                            'is_approved' => true,
                        ]);
                    }
                }
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    private function findMatchingWig($noWig)
    {
        if ($noWig === null || trim((string)$noWig) === "") {
            return null;
        }

        $cleanNoWig = trim((string)$noWig);

        // 1. If numeric ID
        if (is_numeric($cleanNoWig) && (int)$cleanNoWig > 0 && (int)$cleanNoWig < 1000) {
            $wig = \App\Models\MasterWig::find($cleanNoWig);
            if ($wig) return $wig;
        }

        // 2. Extract WIG number (e.g. "WIG 4", "WIG-4", "4")
        $wigNum = null;
        if (preg_match('/WIG\s*[-.]?\s*0*(\d+)/i', $cleanNoWig, $m)) {
            $wigNum = (int)$m[1];
        } elseif (is_numeric($cleanNoWig) && (int)$cleanNoWig <= 20) {
            $wigNum = (int)$cleanNoWig;
        }

        if ($wigNum !== null) {
            $wig = \App\Models\MasterWig::where('judul', 'like', "WIG " . $wigNum . "%")
                ->orWhere('judul', 'like', "WIG-" . $wigNum . "%")
                ->orWhere('judul', 'like', "WIG" . $wigNum . "%")
                ->first();
            if ($wig) return $wig;
        }

        // 3. Match by name LIKE
        $wig = \App\Models\MasterWig::where('judul', 'like', $cleanNoWig . "%")
            ->orWhere('judul', 'like', "%" . $cleanNoWig . "%")
            ->first();
        if ($wig) return $wig;

        // 4. Match K3L keyword if present
        if (stripos($cleanNoWig, 'k3l') !== false || stripos($cleanNoWig, 'keselamatan') !== false || stripos($cleanNoWig, 'frequency rate') !== false) {
            $wig = \App\Models\MasterWig::where(function($q) {
                $q->where('divisi', 'like', '%K3L%')
                  ->orWhere('judul', 'like', '%FREQUENCY RATE%')
                  ->orWhere('judul', 'like', '%ZERO ACCIDENT%')
                  ->orWhere('judul', 'like', '%WIG 4%');
            })->first();
            if ($wig) return $wig;
        }

        return null;
    }

    private function findMatchingLm($judulLm, $wig = null)
    {
        if (!$judulLm || trim((string)$judulLm) === '') {
            return null;
        }

        $cleanJudul = trim((string)$judulLm);
        $bulan = (int)$this->bulan;

        // 1. Extract LM number if present (e.g. "LM-3", "LM 3", "LM.3", "LM3", "LM 03")
        $lmNum = null;
        if (preg_match('/LM\s*[-.]?\s*0*(\d+)/i', $cleanJudul, $m)) {
            $lmNum = (int)$m[1];
        }

        // Get candidate LMs: either from specific WIG or all LMs
        $query = MasterLm::query();
        if ($wig) {
            $query->where('wig_id', $wig->id);
        }
        $candidates = $query->get();

        if ($candidates->isEmpty() && $wig) {
            // Fallback to all LMs if wig has no LMs
            $candidates = MasterLm::all();
        }

        if ($candidates->isEmpty()) {
            return null;
        }

        // Strategy A: Exact title match (case-insensitive)
        $exactMatches = $candidates->filter(function($item) use ($cleanJudul) {
            return strcasecmp(trim($item->judul_lm), $cleanJudul) === 0;
        });
        if ($exactMatches->isNotEmpty()) {
            $activeExact = $exactMatches->first(function($item) use ($bulan) {
                return $item->isActiveInMonth($bulan);
            });
            return $activeExact ?: $exactMatches->first();
        }

        // Strategy B: If LM number was detected (e.g. 3)
        if ($lmNum !== null) {
            $numberMatches = $candidates->filter(function($item) use ($lmNum) {
                if (preg_match('/LM\s*[-.]?\s*0*(\d+)/i', $item->judul_lm, $cm)) {
                    return (int)$cm[1] === $lmNum;
                }
                return false;
            });

            if ($numberMatches->isNotEmpty()) {
                // Prioritize candidates active in target month
                $activeNumbered = $numberMatches->filter(function($item) use ($bulan) {
                    return $item->isActiveInMonth($bulan);
                });

                if ($activeNumbered->count() === 1) {
                    return $activeNumbered->first();
                }

                if ($activeNumbered->count() > 1) {
                    // Pick the active one with highest text similarity
                    $best = null;
                    $bestSim = -1;
                    foreach ($activeNumbered as $cand) {
                        similar_text(strtolower($cleanJudul), strtolower(trim($cand->judul_lm)), $sim);
                        if ($sim > $bestSim) {
                            $bestSim = $sim;
                            $best = $cand;
                        }
                    }
                    if ($best) return $best;
                }

                // If none active in this month, match by text similarity
                $best = null;
                $bestSim = -1;
                foreach ($numberMatches as $cand) {
                    similar_text(strtolower($cleanJudul), strtolower(trim($cand->judul_lm)), $sim);
                    if ($sim > $bestSim) {
                        $bestSim = $sim;
                        $best = $cand;
                    }
                }
                if ($best) return $best;
            }
        }

        // Strategy C: Substring match
        $subMatches = $candidates->filter(function($item) use ($cleanJudul) {
            return stripos($item->judul_lm, $cleanJudul) !== false || stripos($cleanJudul, $item->judul_lm) !== false;
        });
        if ($subMatches->isNotEmpty()) {
            $activeSub = $subMatches->first(function($item) use ($bulan) {
                return $item->isActiveInMonth($bulan);
            });
            return $activeSub ?: $subMatches->first();
        }

        // Strategy D: Fuzzy similarity > 60%
        $best = null;
        $bestSim = 0;
        foreach ($candidates as $cand) {
            similar_text(strtolower($cleanJudul), strtolower(trim($cand->judul_lm)), $sim);
            if ($cand->isActiveInMonth($bulan)) {
                $sim += 10; // boost for active in target month
            }
            if ($sim > $bestSim) {
                $bestSim = $sim;
                $best = $cand;
            }
        }

        if ($best && $bestSim >= 60) {
            return $best;
        }

        return null;
    }
}

