<x-app-layout>


    <!-- Leaflet JS and CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <style>
        #map { height: 400px; border-radius: 1rem; z-index: 1; }
    </style>

    <div class="py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <!-- Welcome Banner -->
            <div class="bg-gradient-to-r from-blue-900 to-blue-700 shadow-xl rounded-xl sm:rounded-lg relative border border-blue-800 z-20">
                <div class="absolute inset-0 overflow-hidden rounded-lg pointer-events-none">
                    <div class="absolute top-0 right-0 -mt-8 -mr-8 w-48 h-48 bg-white opacity-5 rounded-full transform scale-150 pointer-events-none"></div>
                </div>
                
                <div class="p-8 text-white relative z-10 flex flex-col md:flex-row items-center justify-between gap-6">
                    <div>
                        <h3 class="text-3xl font-extrabold tracking-tight mb-2 text-white drop-shadow-md">Pusat Komando 4DX</h3>
                        <p class="text-blue-200 font-medium text-lg flex items-center gap-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                            PLN UID Jawa Barat - Real-time Resume
                        </p>
                    </div>
                    
                </div>
            </div>



            <div class="grid grid-cols-1 gap-6">
                <!-- Scoreboard WIGs -->
                <div class="w-full space-y-4">
                    <div class="bg-white rounded-xl sm:rounded-lg shadow-sm border border-gray-100 p-4 sm:p-6">
                        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
                            <h3 class="text-lg font-bold text-gray-900 flex items-center">
                                <svg class="w-5 h-5 mr-2 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 8v8m-4-5v5m-4-2v2m-2 4h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                Progress Bar Pencapaian WIG dan LM
                            </h3>
                            
                            <!-- Filter Form -->
                            <form method="GET" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-3 w-full md:w-auto">
                                <div class="flex bg-gray-100 p-1 rounded-md">
                                    <button type="submit" name="periode_wig" value="bulanan" class="{{ ($periodeWig ?? 'bulanan') === 'bulanan' ? 'bg-white shadow text-blue-700' : 'text-gray-500 hover:text-gray-700' }} px-4 py-1.5 rounded transition-all">Bulanan</button>
                                    <button type="submit" name="periode_wig" value="tahunan" class="{{ ($periodeWig ?? 'bulanan') === 'tahunan' ? 'bg-white shadow text-blue-700' : 'text-gray-500 hover:text-gray-700' }} px-4 py-1.5 rounded transition-all">Tahunan</button>
                                </div>
                                
                                <div class="flex gap-2">
                                    <select name="bulan" onchange="this.form.submit()" class="text-sm border-gray-300 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm">
                                        @foreach(['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $idx => $namaBulan)
                                            <option value="{{ $idx + 1 }}" {{ $bulan == ($idx + 1) ? 'selected' : '' }}>{{ $namaBulan }}</option>
                                        @endforeach
                                    </select>
                                    
                                    <select name="tahun" onchange="this.form.submit()" class="text-sm border-gray-300 focus:border-blue-500 focus:ring-blue-500 rounded-md shadow-sm">
                                        @for($y = 2024; $y <= 2030; $y++)
                                            <option value="{{ $y }}" {{ $tahun == $y ? 'selected' : '' }}>{{ $y }}</option>
                                        @endfor
                                    </select>
                                </div>
                            </form>
                        </div>
                        
                        <div class="space-y-4">
                            @forelse($wigProgresses ?? [] as $wig)
                                <div x-data="{ expanded: false }" class="bg-gray-50/50 rounded-lg p-4 border border-gray-100 transition-all">
                                    <div @click="expanded = !expanded" class="cursor-pointer group flex justify-between items-center mb-2">
                                        <div class="flex-1">
                                            <div class="flex items-center gap-2">
                                                <h4 class="text-sm font-bold text-gray-800 group-hover:text-blue-600 transition-colors">{{ $wig['judul'] }}</h4>
                                                <svg :class="expanded ? 'rotate-180' : ''" class="w-4 h-4 text-gray-400 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                            </div>
                                            <span class="text-[11px] text-gray-500">
                                                {{ $wig['deskripsi'] ?? '-' }}
                                            </span>
                                        </div>
                                        <div class="text-right ml-4">
                                            @php
                                                $progressColor = $wig['progress'] >= 100 ? 'text-green-600' : ($wig['progress'] >= 95 ? 'text-yellow-500' : 'text-red-500');
                                                $bgColor = $wig['progress'] >= 100 ? 'bg-green-500' : ($wig['progress'] >= 95 ? 'bg-yellow-400' : 'bg-red-500');
                                            @endphp
                                            <span class="text-xl font-black {{ $progressColor }}">{{ $wig['progress'] }}%</span>
                                        </div>
                                    </div>
                                    <div class="w-full bg-gray-200 rounded-full h-2 mb-1">
                                        <div class="{{ $bgColor }} h-2 rounded-full transition-all duration-700 ease-out" style="width: {{ min($wig['progress'], 100) }}%"></div>
                                    </div>

                                    <!-- LM Drill-down List (HIDDEN PER USER REQUEST) -->
                                    {{--
                                    <div x-show="expanded" x-collapse x-cloak class="mt-4 pt-3 border-t border-gray-200/60 space-y-3">
                                        @if(isset($wig['lms']) && count($wig['lms']) > 0)
                                            @foreach($wig['lms'] as $lm)
                                                <div class="pl-4 border-l-2 border-blue-200">
                                                    <div class="flex justify-between items-end mb-1">
                                                        <div class="flex-1 pr-4">
                                                            <span class="text-xs font-semibold text-gray-700">{{ $lm['judul'] }}</span>
                                                            <div class="text-[10px] text-gray-500 mt-0.5">
                                                                Target: {{ number_format($lm['target'], 2) }} {{ $lm['satuan'] }} | Realisasi: {{ number_format($lm['realisasi'], 2) }} {{ $lm['satuan'] }} ({{ ucfirst($lm['polaritas']) }})
                                                            </div>
                                                        </div>
                                                        <div class="text-right">
                                                            @php
                                                                $lmColor = $lm['progress'] >= 100 ? 'text-green-600' : ($lm['progress'] >= 95 ? 'text-yellow-500' : 'text-red-500');
                                                                $lmBg = $lm['progress'] >= 100 ? 'bg-green-500' : ($lm['progress'] >= 95 ? 'bg-yellow-400' : 'bg-red-500');
                                                            @endphp
                                                            <span class="text-sm font-bold {{ $lmColor }}">{{ $lm['progress'] }}%</span>
                                                        </div>
                                                    </div>
                                                    <div class="w-full bg-gray-200 rounded-full h-1.5">
                                                        <div class="{{ $lmBg }} h-1.5 rounded-full transition-all duration-700" style="width: {{ min($lm['progress'], 100) }}%"></div>
                                                    </div>
                                                </div>
                                            @endforeach
                                        @else
                                            <div class="text-xs text-gray-400 italic py-1">Tidak ada data LM yang aktif.</div>
                                        @endif
                                    </div>
                                    --}}
                                </div>
                            @empty
                                <div class="text-center py-8 text-gray-500 bg-gray-50 rounded-lg border border-gray-100">Belum ada WIG yang didefinisikan.</div>
                            @endforelse
                        </div>
                    </div>


                </div>


            </div>

            <!-- Rincian Performa WIG Section -->
<div class="grid grid-cols-1 gap-6 mb-6">
<div class="w-full space-y-4">
<div class="bg-white rounded-lg shadow-sm border border-gray-100 p-6">
<h3 class="text-lg font-bold text-gray-900 mb-6 flex items-center">
                        <svg class="w-5 h-5 mr-2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 8v8m-4-5v5m-4-2v2m-2 4h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        RINCIAN PERFORMA WIG
                    </h3>
                    <div class="space-y-4" x-data="{ activeTab: {{ $wigs->first()->id ?? 'null' }} }">
                        <!-- TABS -->
                        @if($wigs->count() > 0)
                            <div class="flex overflow-x-auto whitespace-nowrap gap-2 mb-2 border-b border-gray-200 pb-3 custom-scrollbar" style="-webkit-overflow-scrolling: touch;">
                                @foreach($wigs as $wig)
                                    <button @click="activeTab = {{ $wig->id }}"
                                            :style="activeTab === {{ $wig->id }} ? 'background-color: #0b2256; color: white; border-color: #0b2256; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);' : 'background-color: #f3f4f6; color: #4b5563; border-color: #d1d5db;'"
                                            class="px-4 py-2 rounded-md text-xs font-bold transition-all border outline-none hover:bg-gray-200 flex-shrink-0">
                                        {{ $wig->judul }}
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @forelse($wigs as $wig)
                            @php
                                $pctUid = $wig->capaian;
                                $isExceed = $pctUid >= 100;
                                $wigLms = $lms->where('wig_id', $wig->id);
                                $bulanT = $bulan;
                                
                                $namaBulanTarget = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$targetBulan - 1] ?? '';
                                $namaBulanPrev = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$prevBulan - 1] ?? '';
                            @endphp
                            
                            <div x-show="activeTab === {{ $wig->id }}" x-cloak class="bg-white p-4 rounded-xl border border-gray-200 shadow-sm transition-all duration-300">
                                <!-- Infografis WIG & LM -->
                                <div class="flex flex-col gap-5 mb-6">
                                    <!-- KIRI: WIG Card & Tabel WIG -->
                                    <div class="w-full flex flex-col gap-4">
                                        <!-- Grid WIG Performance & Proyeksi Realisasi WIG -->
                                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                                            <!-- WIG Card -->
                                            <div class="w-full bg-white rounded-lg shadow-sm border border-[#0b2256] overflow-hidden flex flex-col">
                                                <div class="bg-[#0b2256] text-white px-3 py-2 text-[10px] font-bold uppercase truncate">
                                                    WIG PERFORMANCE | {{ $isExceed ? 'EXCEEDED TARGET' : 'PERFORMANCE WATCH' }}
                                                </div>
                                                <div class="p-3 flex-1 flex flex-col sm:flex-row">
                                                    <div class="w-full sm:w-1/2 text-center flex flex-col justify-center items-center px-2 py-2">
                                                        <div class="text-2xl font-bold text-[#0b2256]">{{ number_format($wig->total_target ?? 0, 2) }} <span class="text-sm">{{ $wig->satuan->name ?? '' }}</span></div>
                                                        <div class="text-[10px] font-bold text-gray-700 mt-1">Target WIG UID Jabar</div>
                                                        <div class="text-[9px] text-gray-500 mt-1">Realisasi: {{ number_format($wig->total_realisasi ?? 0, 2) }} {{ $wig->satuan->name ?? '' }}</div>
                                                    </div>
                                                    <div class="w-full sm:w-1/2 border-t sm:border-t-0 sm:border-l border-gray-200 mt-2 sm:mt-0 pt-2 sm:pt-0 sm:pl-3 flex flex-col justify-between">
                                                        <div>
                                                            <div class="text-[9px] font-bold text-gray-800 uppercase mb-1 pb-1 border-b border-gray-100">
                                                                CAPAIAN WIG BULAN LALU ({{ strtoupper($namaBulanPrev) }})
                                                            </div>
                                                            <div class="flex items-center gap-3">
                                                                <div class="text-xl font-black {{ ($wig->capaian_prev ?? 0) >= 100 ? 'text-green-600' : 'text-orange-500' }}">
                                                                    {{ number_format($wig->capaian_prev ?? 0, 2) }} %
                                                                </div>
                                                                <div class="flex flex-col">
                                                                    <div class="text-[9px] text-gray-500 font-medium">Target: <span class="font-bold text-gray-700">{{ number_format($wig->total_target_prev ?? 0, 2) }}</span></div>
                                                                    <div class="text-[9px] text-gray-500 font-medium">Realisasi: <span class="font-bold text-gray-700">{{ number_format($wig->total_realisasi_prev ?? 0, 2) }}</span></div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="mt-2">
                                                            <div class="text-[8px] font-bold text-gray-400 text-center mb-0.5">TREND WIG (%)</div>
                                                            <div class="h-6 relative w-full group">
                                                                @php
                                                                    $trendValues = $wig->trend_capaian ?? [];
                                                                    $maxVal = max(100, count($trendValues) ? max($trendValues) : 0) * 1.1;
                                                                    if ($maxVal == 0) $maxVal = 100;
                                                                    
                                                                    $xStep = $bulanT > 1 ? 90 / ($bulanT - 1) : 0;
                                                                    $points = [];
                                                                    $xPos = 5;
                                                                    
                                                                    for($i=1; $i<=$bulanT; $i++) {
                                                                        $val = $trendValues[$i] ?? 0;
                                                                        $yPos = 90 - ($val / $maxVal) * 80;
                                                                        $points[] = "{$xPos},{$yPos}";
                                                                        $xPos += $xStep;
                                                                    }
                                                                    $pointsStr = implode(" ", $points);
                                                                @endphp
                                                                
                                                                <svg viewBox="0 0 100 100" class="absolute inset-0 w-full h-full" preserveAspectRatio="none">
                                                                    <polyline points="{{ $pointsStr }}" fill="none" stroke="#3b82f6" stroke-width="1.5" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" />
                                                                </svg>
                                                                
                                                                @php $xPos = 5; @endphp
                                                                @for($i=1; $i<=$bulanT; $i++)
                                                                    @php
                                                                        $val = $trendValues[$i] ?? 0;
                                                                        $yPos = 90 - ($val / $maxVal) * 80;
                                                                    @endphp
                                                                    <div class="absolute w-[7px] h-[7px] bg-white border border-blue-500 rounded-full hover:bg-blue-100 hover:scale-125 transition-transform" 
                                                                         style="left: {{ $xPos }}%; top: {{ $yPos }}%; transform: translate(-50%, -50%); cursor: pointer;"
                                                                         title="Bulan {{ ['JAN','FEB','MAR','APR','MEI','JUN','JUL','AGU','SEP','OKT','NOV','DES'][$i-1] }}: {{ $val }}%">
                                                                    </div>
                                                                    @php $xPos += $xStep; @endphp
                                                                @endfor
                                                            </div>
                                                            <div class="flex justify-between text-[7px] text-gray-400 font-bold mt-1">
                                                                <span>JAN</span>
                                                                <span>..</span>
                                                                <span>{{ strtoupper(substr(['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'][$bulan - 1], 0, 3)) }}</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- 2 KOTAK PROYEKSI REALISASI WIG (DISAMPING WIG PERFORMANCE) -->
                                            <div class="w-full bg-white rounded-lg shadow-sm border border-[#0b2256] overflow-hidden flex flex-col">
                                                <div class="bg-[#0b2256] text-white px-3 py-2 text-[10px] font-bold uppercase truncate flex items-center gap-1.5">
                                                    <svg class="w-3.5 h-3.5 text-blue-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                                                    PROYEKSI REALISASI WIG BULANAN | {{ ($wig->proyeksi_capaian !== null && $wig->proyeksi_capaian >= 100) ? 'EXCEEDED TARGET' : 'PROJECTION WATCH' }}
                                                </div>
                                                <div class="p-3 flex-1 flex flex-col sm:flex-row">
                                                    <!-- Kotak 1: Proyeksi Realisasi Bulanan -->
                                                    <div class="w-full sm:w-1/2 text-center flex flex-col justify-center items-center px-2 py-2">
                                                        <div class="text-2xl font-bold text-[#0b2256]">
                                                            {{ $wig->proyeksi_realisasi !== null ? number_format($wig->proyeksi_realisasi, 2) : '0.00' }} 
                                                            <span class="text-sm font-semibold text-gray-700">{{ $wig->satuan->name ?? '' }}</span>
                                                        </div>
                                                        <div class="text-[10px] font-bold text-gray-700 mt-1 uppercase tracking-wider">Proyeksi Realisasi Bulanan</div>
                                                        <div class="text-[9px] text-gray-500 mt-1">UID Jawa Barat</div>
                                                    </div>
                                                    <!-- Kotak 2: Proyeksi Capaian (%) -->
                                                    <div class="w-full sm:w-1/2 border-t sm:border-t-0 sm:border-l border-gray-200 mt-2 sm:mt-0 pt-2 sm:pt-0 sm:pl-3 flex flex-col justify-center items-center text-center">
                                                        <div class="text-[9px] font-bold text-gray-800 uppercase mb-1 pb-1 border-b border-gray-100 w-full text-center">
                                                            PROYEKSI CAPAIAN WIG
                                                        </div>
                                                        <div class="flex items-center justify-center my-auto">
                                                            <div class="text-2xl font-black {{ ($wig->proyeksi_capaian !== null && $wig->proyeksi_capaian >= 100) ? 'text-green-600' : 'text-orange-500' }}">
                                                                {{ $wig->proyeksi_capaian !== null ? number_format($wig->proyeksi_capaian, 2) : '0.00' }} %
                                                            </div>
                                                        </div>
                                                        <div class="mt-2">
                                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-bold {{ ($wig->proyeksi_capaian !== null && $wig->proyeksi_capaian >= 100) ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                                                                {{ ($wig->proyeksi_capaian !== null && $wig->proyeksi_capaian >= 100) ? 'EXCEEDED TARGET' : 'PROJECTION WATCH' }}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Tabel WIG per UP3 -->
                                        <div class="overflow-x-auto border border-gray-300 rounded-md bg-white shadow-sm">
                                            <table class="w-full text-xs text-left">
                                                <thead class="bg-[#d9edf7] text-gray-800 uppercase font-bold text-[10px] border-b border-gray-300">
                                                    <tr>
                                                        <th rowspan="2" class="px-2 py-1.5 border-r border-gray-300 text-center align-middle">UNIT</th>
                                                        <th colspan="3" class="px-2 py-1.5 border-r border-gray-300 text-center border-b">{{ strtoupper($namaBulanPrev) }}</th>
                                                        <th colspan="3" class="px-2 py-1.5 text-center border-b">{{ strtoupper($namaBulanTarget) }}</th>
                                                    </tr>
                                                    <tr>
                                                        <th class="px-2 py-1 border-r border-gray-300 text-center bg-[#eef7fc]">Target</th>
                                                        <th class="px-2 py-1 border-r border-gray-300 text-center bg-[#eef7fc]">Realisasi</th>
                                                        <th class="px-2 py-1 border-r border-gray-300 text-center bg-[#eef7fc]">Capaian (%)</th>
                                                        <th class="px-2 py-1 border-r border-gray-300 text-center">Target</th>
                                                        <th class="px-2 py-1 border-r border-gray-300 text-center">Realisasi</th>
                                                        <th class="px-2 py-1 text-center">Capaian (%)</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-200">
                                                    <!-- UID Row -->
                                                    <tr class="bg-[#fcf8e3]">
                                                        <td class="px-2 py-1.5 border-r border-gray-300 font-bold whitespace-nowrap">UID Jawa Barat</td>
                                                        <!-- prev -->
                                                        <td class="px-2 py-1.5 border-r border-gray-300 text-right font-bold text-gray-500">{{ number_format($wig->total_target_prev ?? 0, 2) }}</td>
                                                        <td class="px-2 py-1.5 border-r border-gray-300 text-right font-bold text-gray-500">{{ number_format($wig->total_realisasi_prev ?? 0, 2) }}</td>
                                                        <td class="px-2 py-1.5 border-r border-gray-300 text-right font-bold text-gray-500 {{ ($wig->capaian_prev ?? 0) >= 100 ? 'text-green-600' : '' }}">{{ number_format($wig->capaian_prev ?? 0, 2) }}%</td>
                                                        <!-- current -->
                                                        <td class="px-2 py-1.5 border-r border-gray-300 text-right font-bold">{{ number_format($wig->total_target ?? 0, 2) }}</td>
                                                        <td class="px-2 py-1.5 border-r border-gray-300 text-right font-bold">{{ number_format($wig->total_realisasi ?? 0, 2) }}</td>
                                                        <td class="px-2 py-1.5 text-right font-bold">{{ number_format($pctUid, 2) }}%</td>
                                                    </tr>
                                                    <!-- UP3 Rows -->
                                                    @foreach($filteredUp3sByWig[$wig->id] as $up3)
                                                        @php
                                                            $uData = $wigUnitData[$wig->id][$up3->id] ?? null;
                                                        @endphp
                                                        <tr class="hover:bg-gray-50">
                                                            <td class="px-2 py-1.5 border-r border-gray-300 whitespace-nowrap">{{ $up3->name }}</td>
                                                            <td class="px-2 py-1.5 border-r border-gray-300 text-right bg-[#eef7fc]/30">{{ number_format($uData['prev']['t'] ?? 0, 2) }}</td>
                                                            <td class="px-2 py-1.5 border-r border-gray-300 text-right bg-[#eef7fc]/30">{{ number_format($uData['prev']['r'] ?? 0, 2) }}</td>
                                                            <td class="px-2 py-1.5 border-r border-gray-300 text-right font-semibold bg-[#eef7fc]/30 {{ ($uData['prev']['pct'] ?? 0) >= 100 ? 'text-green-600' : '' }}">{{ number_format($uData['prev']['pct'] ?? 0, 2) }}%</td>
                                                            <td class="px-2 py-1.5 border-r border-gray-300 text-right">{{ number_format($uData['cur']['t'] ?? 0, 2) }}</td>
                                                            <td class="px-2 py-1.5 border-r border-gray-300 text-right">{{ number_format($uData['cur']['r'] ?? 0, 2) }}</td>
                                                            <td class="px-2 py-1.5 text-right font-semibold {{ ($uData['cur']['pct'] ?? 0) >= 100 ? 'text-green-600' : '' }}">{{ number_format($uData['cur']['pct'] ?? 0, 2) }}%</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                    
                                    <!-- KANAN: LM Cards Container (HIDDEN PER USER REQUEST) -->
                                    {{--
                                    <div class="w-full bg-white p-3 rounded-lg border border-gray-200 shadow-sm">
                                        <div class="text-[10px] font-bold text-[#0b2256] uppercase mb-3 border-b border-gray-200 pb-2">PERFORMA LEAD MEASURE</div>
                                        @if($wigLms->count() > 0)
                                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.75rem;">
                                                @foreach($wigLms as $idx => $lm)
                                                    @php
                                                        $lmPct = $lm->capaian;
                                                        $lmColor = $lmPct >= 100 ? 'text-green-600' : 'text-red-600';
                                                        $lmBadge = $lmPct >= 100 ? 'bg-green-500' : 'bg-red-500';
                                                        $lmStatus = $lmPct >= 100 ? 'EXCEEDED TARGET' : 'PERFORMANCE WATCH';
                                                        
                                                        // Fetch LM menang kalah data which was built in controller
                                                        $mkLevel = 'up3';
                                                        $menang = count($rtMenangKalah[$lm->id][$mkLevel]['menang'] ?? []);
                                                        $kalah = count($rtMenangKalah[$lm->id][$mkLevel]['kalah'] ?? []);
                                                    @endphp
                                                    <div class="bg-gray-50 border border-gray-300 rounded-lg flex flex-col items-center justify-center p-3 text-center border-t-4 {{ $lmPct >= 100 ? 'border-t-green-500' : 'border-t-red-500' }} shadow-sm hover:shadow-md transition-shadow">
                                                        <div class="text-[10px] font-bold text-gray-700 leading-tight mb-2 h-[26px] overflow-hidden line-clamp-2" title="{{ $lm->judul_lm }}">LM {{ $loop->iteration }} - {{ preg_replace('/^LM\s*-?\s*\d+\s*/i', '', $lm->judul_lm) }}</div>
                                                        <div class="text-xl font-bold {{ $lmColor }} mb-1">{{ number_format($lmPct, 2) }} %</div>
                                                        <div class="text-[9px] font-bold text-gray-500 mb-2">Target: {{ $formatLmValue($lm->total_target, $lm->satuan->name ?? '') }} | Real: {{ $formatLmValue($lm->total_realisasi, $lm->satuan->name ?? '') }}</div>
                                                        <div class="{{ $lmBadge }} text-white text-[9px] font-bold px-3 py-0.5 rounded-full mb-2">{{ $lmStatus }}</div>
                                                        <div class="text-[9px] font-bold text-gray-800">{{ strtoupper($mkLevel) }} Menang: {{ $menang }} | {{ strtoupper($mkLevel) }} Kalah: {{ $kalah }}</div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @else
                                            <div class="flex flex-col items-center justify-center bg-gray-50 border border-gray-200 rounded-lg text-gray-400 italic text-xs py-8">
                                                Tidak ada data Lead Measure yang terkait dengan WIG ini.
                                            </div>
                                        @endif
                                    </div>
                                    --}}
                                </div>
                            </div>
                        @empty
                            <div class="col-span-full text-center py-8 text-gray-500 bg-gray-50 rounded-lg border border-gray-100">Belum ada WIG yang didefinisikan.</div>
                        @endforelse
                    </div>
                </div>
            </div>

            
</div>

<!-- Trend Chart Section -->
            <div x-data="{ chartType: 'wig' }" class="mt-6 bg-white rounded-lg shadow-sm border border-gray-100 p-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
                    <h3 class="text-lg font-bold text-gray-900 flex items-center">
                        <svg class="w-5 h-5 mr-2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"></path></svg>
                        Grafik Tren Capaian WIG
                    </h3>
                </div>
                <div class="relative h-[450px] md:h-[400px] w-full">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>

            <!-- Map Widget (Dynamic) -->
            <div class="mt-6 bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden" 
                 x-data="mapController(@js($wigs), @js($dynamicMapData))">
                <div class="p-6 border-b border-gray-50 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-gray-50/30">
                    <div class="w-full sm:w-auto">
                        <h3 class="text-lg font-bold text-gray-900 flex items-center uppercase">
                            <svg class="w-5 h-5 mr-2 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                            Peta Performa Capaian <span class="ml-1" x-text="mapLevel"></span>
                        </h3>
                        <p class="text-xs text-gray-500 mt-1">Distribusi pencapaian berdasarkan lokasi per Lead Measure</p>
                    </div>
                    <div class="flex bg-gray-200/50 p-1 rounded-lg w-full sm:w-auto overflow-x-auto">
                        <button @click="setMapLevel('up3')" :class="mapLevel === 'up3' ? 'bg-white shadow text-blue-700 font-bold' : 'text-gray-500 hover:text-gray-700'" class="flex-1 sm:flex-none px-4 py-1.5 text-sm rounded-md transition-all">UP3</button>
                        <button @click="setMapLevel('ulp')" :class="mapLevel === 'ulp' ? 'bg-white shadow text-blue-700 font-bold' : 'text-gray-500 hover:text-gray-700'" class="flex-1 sm:flex-none px-4 py-1.5 text-sm rounded-md transition-all">ULP</button>
                    </div>
                </div>
                
                <!-- WIG Tabs -->
                <div class="border-b border-gray-200 px-6 pt-4 bg-white">
                    <nav class="flex overflow-x-auto gap-6 hide-scrollbar" aria-label="Tabs">
                        <template x-for="wig in wigs" :key="wig.id">
                            <button @click="selectWig(wig.id)" 
                                    :class="selectedWig === wig.id ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
                                    class="whitespace-nowrap pb-3 px-1 border-b-2 font-bold text-sm transition-all flex items-center gap-2">
                                <span class="w-5 h-5 rounded-full text-[10px] flex items-center justify-center font-bold"
                                      :class="selectedWig === wig.id ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-500'"
                                      x-text="wig.id"></span>
                                <span x-text="wig.judul"></span>
                            </button>
                        </template>
                    </nav>
                </div>
                
                <!-- LM Pills -->
                <div class="px-6 py-4 bg-slate-50 border-b border-gray-100 flex flex-col gap-3" x-show="currentLms.length > 0" x-cloak>
                    <div class="flex flex-wrap gap-2 items-center">
                        <span class="text-xs font-bold text-slate-500 mr-2 uppercase tracking-wider">Pilih LM:</span>
                        <template x-for="(lm, index) in currentLms" :key="lm.id">
                            <button @click="selectLm(lm.id)"
                                    :class="selectedLm === lm.id ? 'bg-blue-600 text-white shadow-md border-blue-600 transform scale-105' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50 hover:border-blue-300'"
                                    class="px-4 py-1.5 text-xs font-bold rounded-full border transition-all duration-200">
                                <span x-text="(lm.judul_lm.match(/^LM-\d+/i) || [])[0] || ('LM ' + (index + 1))"></span>
                            </button>
                        </template>
                    </div>
                    
                    <!-- Selected LM Description -->
                    <div x-show="selectedLm !== null" class="bg-blue-50 border border-blue-100 text-blue-800 px-4 py-3 rounded-lg text-sm font-semibold flex items-start" x-transition>
                        <svg class="w-5 h-5 mr-2 text-blue-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                        <span x-text="currentLms.find(l => l.id === selectedLm)?.judul_lm || ''"></span>
                    </div>
                </div>
                
                <!-- Map Container -->
                <div class="p-4 relative bg-gray-100/50" x-show="selectedLm !== null" x-cloak>
                    <div id="map" class="shadow-inner rounded-xl border border-gray-200 z-0" style="height: 480px;"></div>
                </div>

                <!-- Capaian LM Realtime Section (Tabel) -->
                <div class="border-t border-gray-200 bg-white p-6">
                  <div class="mb-4">
                      @if($latestSesiWig)
                          <div>
                              <h3 class="text-lg font-bold text-gray-900 flex items-center">
                                  <svg class="w-5 h-5 mr-2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                  Matriks Capaian Lead Measure
                              </h3>
                              <p class="text-xs text-gray-500 mt-1">s.d Tanggal {{ \Carbon\Carbon::parse($latestSesiWig->tanggal_pelaksanaan)->format('d/m/Y') }} (Sesi WIG Minggu Ke-{{ $latestSesiWig->minggu_ke }})</p>
                          </div>
                      @else
                          <div>
                              <h3 class="text-lg font-bold text-gray-900 flex items-center">
                                  <svg class="w-5 h-5 mr-2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                  Matriks Capaian Lead Measure
                              </h3>
                              <p class="text-xs text-gray-500 mt-1">Belum ada Sesi WIG di bulan ini</p>
                          </div>
                      @endif
                  </div>
                
                @if($latestSesiWig)
                <div class="mt-4">
                    @foreach($wigs as $wig)
                        @php $wigLms = $wigs->where('id', $wig->id)->first()->masterLms ?? collect(); @endphp
                        @if($wigLms->count() > 0)
                            @foreach($wigLms as $lm)
                                <!-- Container Tabel LM Dinamis -->
                                <div x-show="selectedLm === {{ $lm->id }}" x-cloak>
                                    <div class="grid grid-cols-1 xl:grid-cols-4 gap-6 items-start mb-8">
                                        <!-- Kiri: Tabel LM -->
                                        <div class="xl:col-span-3 w-full">
                                            <div class="bg-white overflow-hidden shadow-sm rounded-xl sm:rounded-xl border border-gray-200">
                                                <div class="p-3 bg-gray-50 border-b border-gray-200">
                                                    <h5 class="text-xs font-bold text-gray-800">{{ $lm->judul_lm }}</h5>
                                                </div>
                                                <div class="overflow-x-auto">
                                                    <table class="min-w-full divide-y divide-gray-300 text-[10px]">
                                                        <thead class="bg-gray-100">
                                                            <tr>
                                                                <th rowspan="2" class="px-3 py-2 border border-gray-300 text-left font-bold text-gray-800 sticky left-0 bg-gray-100 z-10 whitespace-nowrap">UNIT</th>
                                                                <th rowspan="2" class="px-2 py-2 border border-gray-300 text-center font-bold text-gray-800 bg-gray-100 whitespace-nowrap">TARGET BULANAN</th>
                                                                <th rowspan="2" class="px-2 py-2 border border-gray-300 text-center font-bold text-gray-800 bg-gray-100 whitespace-nowrap">CARRY OVER BULAN LALU</th>
                                                                @foreach($sesi_wigs_matrix as $sw)
                                                                    <th colspan="4" class="px-2 py-1 border border-gray-300 text-center font-bold text-gray-800 bg-indigo-50">
                                                                        @php
                                                                            $headerLabel = 'MINGGU ' . $sw->minggu_ke;
                                                                            if (strtolower(trim($sw->tipe_sesi ?? 'mingguan')) === 'mingguan') {
                                                                                $swTahun = isset($sw->tahun) ? $sw->tahun : (isset($tahun) ? $tahun : date('Y'));
                                                                                $swBulan = isset($sw->bulan) ? $sw->bulan : (isset($bulan) ? $bulan : date('m'));
                                                                                $weeks = \App\Models\MasterPeriode::getWeekDates($swTahun, $swBulan);
                                                                                $weekKey = 'target_m' . $sw->minggu_ke;
                                                                                if (isset($weeks[$weekKey])) {
                                                                                    $start = \Carbon\Carbon::parse($weeks[$weekKey]['start'])->format('d M');
                                                                                    $end = \Carbon\Carbon::parse($weeks[$weekKey]['end'])->format('d M');
                                                                                    $headerLabel .= '<br><span class="text-[9px] font-normal text-slate-500 leading-tight">(' . $start . ' - ' . $end . ')</span>';
                                                                                }
                                                                            } elseif (strtolower(trim($sw->tipe_sesi)) === 'bulanan') {
                                                                                $headerLabel = 'BULANAN';
                                                                            }
                                                                        @endphp
                                                                        {!! $headerLabel !!}
                                                                    </th>
                                                                @endforeach
                                                                <th rowspan="2" class="px-2 py-2 border border-gray-300 text-center font-bold text-gray-800 bg-gray-100 whitespace-nowrap">REALISASI BULANAN</th>
                                                                <th rowspan="2" class="px-2 py-2 border border-gray-300 text-center font-bold text-gray-800 bg-gray-100 whitespace-nowrap">% CAPAIAN BULANAN</th>
                                                            </tr>
                                                            <tr>
                                                                @foreach($sesi_wigs_matrix as $sw)
                                                                    <th class="px-1 py-1 border border-gray-300 text-center font-semibold text-gray-700 bg-gray-50 whitespace-nowrap">TARGET</th>
                                                                    <th class="px-1 py-1 border border-gray-300 text-center font-semibold text-gray-700 bg-gray-50 whitespace-nowrap">REALISASI</th>
                                                                    <th class="px-1 py-1 border border-gray-300 text-center font-semibold text-gray-700 bg-gray-50 whitespace-nowrap">PENCAPAIAN (%)</th>
                                                                    <th class="px-1 py-1 border border-gray-300 text-center font-semibold text-gray-700 bg-gray-50 w-8 whitespace-nowrap" title="Tren terhadap Realisasi Minggu Sebelumnya">TREN</th>
                                                                @endforeach
                                                            </tr>
                                                        </thead>
                                                        <tbody class="bg-white divide-y divide-gray-200">
                                                            <!-- Baris UID Jabar -->
                                                            <tr class="bg-indigo-50 border-b-2 border-indigo-200">
                                                                <td class="px-3 py-1 border border-gray-300 font-black text-indigo-900 whitespace-nowrap sticky left-0 bg-indigo-50 z-10 uppercase">
                                                                    UID JABAR
                                                                </td>
                                                                @php
                                                                    $uidTargetBulanan = $matrixTargetBulanan[$lm->id][1] ?? 0;
                                                                    $uidDefisitBulanLalu = $matrixDefisitBulanLalu[$lm->id][1] ?? 0;
                                                                    $isPercent = (($lm->satuan_id ?? null) == 1) || (trim($lm->satuan->name ?? '') === '%');
                                                                    $totalUidRealisasiBulan = 0;
                                                                    $countUidMingguReal = 0;
                                                                @endphp
                                                                <td class="px-1 py-1 border border-gray-300 text-right font-black text-indigo-900 bg-indigo-50/50 whitespace-nowrap">{{ $formatLmValue($uidTargetBulanan, $lm->satuan->name ?? '') }}</td>
                                                                <td class="px-1 py-1 border border-gray-300 text-right font-black text-amber-900 bg-amber-50/50 whitespace-nowrap">{{ $formatLmValue($uidDefisitBulanLalu, $lm->satuan->name ?? '') }}</td>
                                                                @foreach($sesi_wigs_matrix as $sw)
                                                                    @php
                                                                        $uidTarget = $matrixTargetPlusCO[$lm->id][1][$sw->id] ?? ($matrixTargets[$lm->id][1][$sw->id] ?? 0);
                                                                        $uidRealisasi = $matrixRealisasi[$lm->id][1][$sw->id] ?? 0;
                                                                        if ($uidRealisasi > 0) {
                                                                            $totalUidRealisasiBulan += $uidRealisasi;
                                                                            $countUidMingguReal++;
                                                                        }
                                                                        $uidPencapaian = $calcCapaian($uidTarget, $uidRealisasi, $lm->polaritas ?? 'positif');
                                                                        $uidBgColor = '';
                                                                        if ($uidPencapaian !== null) {
                                                                            $uidBgColor = $uidPencapaian >= 100 ? 'bg-green-500 text-white' : 'bg-red-500 text-white';
                                                                        }
                                                                        $prevSw = $sesi_wigs_month->where('minggu_ke', $sw->minggu_ke - 1)->first();
                                                                        $prevUidRealisasi = 0;
                                                                        $uidTrendIcon = '<span class="text-gray-400">-</span>';
                                                                        if ($prevSw) {
                                                                            $prevUidRealisasi = $matrixRealisasi[$lm->id][1][$prevSw->id] ?? 0;
                                                                            if ($uidRealisasi > $prevUidRealisasi) {
                                                                                $uidTrendIcon = '<svg class="w-4 h-4 text-green-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>';
                                                                            } else if ($uidRealisasi < $prevUidRealisasi) {
                                                                                $uidTrendIcon = '<svg class="w-4 h-4 text-red-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 14l-7 7m0 0l-7-7m7 7V3"></path></svg>';
                                                                            } else {
                                                                                $uidTrendIcon = '<svg class="w-4 h-4 text-gray-400 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 12h14"></path></svg>';
                                                                            }
                                                                        }
                                                                    @endphp
                                                                    <td class="px-1 py-1 border border-gray-300 text-right font-black text-indigo-900 whitespace-nowrap">{{ $formatLmValue($uidTarget, $lm->satuan->name ?? '') }}</td>
                                                                    <td class="px-1 py-1 border border-gray-300 text-right font-black text-indigo-900 whitespace-nowrap">{{ $formatLmValue($uidRealisasi, $lm->satuan->name ?? '') }}</td>
                                                                    <td class="px-1 py-1 border border-gray-300 text-right font-black {{ $uidPencapaian !== null ? $uidBgColor : 'text-gray-400' }} whitespace-nowrap">{{ $uidPencapaian !== null ? $uidPencapaian . '%' : '-' }}</td>
                                                                    <td class="px-1 py-1 border border-gray-300 text-center bg-slate-50">{!! $uidTrendIcon !!}</td>
                                                                @endforeach
                                                                @php
                                                                    $finalUidRealBulan = $isPercent ? ($countUidMingguReal > 0 ? $totalUidRealisasiBulan / $countUidMingguReal : 0) : $totalUidRealisasiBulan;
                                                                    $uidCapaianBulan = $calcCapaian($uidTargetBulanan, $finalUidRealBulan, $lm->polaritas ?? 'positif');
                                                                    $uidBgCapaianBulan = '';
                                                                    if ($uidCapaianBulan !== null) {
                                                                        $uidBgCapaianBulan = $uidCapaianBulan >= 100 ? 'bg-green-500 text-white' : 'bg-red-500 text-white';
                                                                    }
                                                                @endphp
                                                                <td class="px-1 py-1 border border-gray-300 text-right font-black text-indigo-900 bg-indigo-50/50 whitespace-nowrap">{{ $formatLmValue($finalUidRealBulan, $lm->satuan->name ?? '') }}</td>
                                                                <td class="px-1 py-1 border border-gray-300 text-right {{ $uidCapaianBulan !== null ? 'font-black ' . $uidBgCapaianBulan : 'text-center text-gray-400 font-bold' }} whitespace-nowrap">{{ $uidCapaianBulan !== null ? $uidCapaianBulan . '%' : '-' }}</td>
                                                            </tr>
                                                            @foreach($filteredUp3sByWig[$lm->wig_id] ?? $up3s as $up3)
                                                                @php
                                                                    $up3Ulps = $allUlps->where('parent_id', $up3->id);
                                                                    $isExpanded = false;
                                                                    $up3TargetBulanan = $matrixTargetBulanan[$lm->id][$up3->id] ?? 0;
                                                                    $up3DefisitBulanLalu = $matrixDefisitBulanLalu[$lm->id][$up3->id] ?? 0;
                                                                    $totalUp3RealisasiBulan = 0;
                                                                    $countUp3MingguReal = 0;
                                                                @endphp
                                                                <tr class="hover:bg-slate-200 transition-colors bg-slate-100 cursor-pointer up3-row-rt" onclick="toggleUlpsRt('{{$lm->id}}-{{$up3->id}}')">
                                                                    <td class="px-3 py-1 border border-gray-300 font-bold text-indigo-900 whitespace-nowrap sticky left-0 bg-slate-100 z-10">
                                                                        <div class="flex items-center justify-between">
                                                                            <span>{{ $up3->name }}</span>
                                                                            <svg id="icon-rt-{{$lm->id}}-{{$up3->id}}" class="w-3 h-3 text-gray-500 transform transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                                                        </div>
                                                                    </td>
                                                                    <td class="px-1 py-1 border border-gray-300 text-right font-black text-indigo-900 bg-slate-100 whitespace-nowrap">{{ $formatLmValue($up3TargetBulanan, $lm->satuan->name ?? '') }}</td>
                                                                    <td class="px-1 py-1 border border-gray-300 text-right font-black text-amber-900 bg-amber-50/50 whitespace-nowrap">{{ $formatLmValue($up3DefisitBulanLalu, $lm->satuan->name ?? '') }}</td>
                                                                    @foreach($sesi_wigs_matrix as $sw)
                                                                        @php
                                                                            $up3Target = $matrixTargetPlusCO[$lm->id][$up3->id][$sw->id] ?? ($matrixTargets[$lm->id][$up3->id][$sw->id] ?? 0);
                                                                            $up3Realisasi = $matrixRealisasi[$lm->id][$up3->id][$sw->id] ?? 0;
                                                                            if ($up3Realisasi > 0) {
                                                                                $totalUp3RealisasiBulan += $up3Realisasi;
                                                                                $countUp3MingguReal++;
                                                                            }
                                                                            $up3Pencapaian = $calcCapaian($up3Target, $up3Realisasi, $lm->polaritas ?? 'positif');
                                                                            $up3BgColor = '';
                                                                            if ($up3Pencapaian !== null) {
                                                                                $up3BgColor = $up3Pencapaian >= 100 ? 'bg-green-500 text-white' : 'bg-red-500 text-white';
                                                                            }
                                                                            
                                                                            $prevSw = $sesi_wigs_month->where('minggu_ke', $sw->minggu_ke - 1)->first();
                                                                            $prevUp3Realisasi = 0;
                                                                            $up3TrendIcon = '<span class="text-gray-400">-</span>';
                                                                            if ($prevSw) {
                                                                                $prevUp3Realisasi = $matrixRealisasi[$lm->id][$up3->id][$prevSw->id] ?? 0;
                                                                                if ($up3Realisasi > $prevUp3Realisasi) {
                                                                                    $up3TrendIcon = '<svg class="w-4 h-4 text-green-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>';
                                                                                } else if ($up3Realisasi < $prevUp3Realisasi) {
                                                                                    $up3TrendIcon = '<svg class="w-4 h-4 text-red-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 14l-7 7m0 0l-7-7m7 7V3"></path></svg>';
                                                                                } else {
                                                                                    $up3TrendIcon = '<svg class="w-4 h-4 text-gray-400 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 12h14"></path></svg>';
                                                                                }
                                                                            }
                                                                        @endphp
                                                                        <td class="px-1 py-1 border border-gray-300 text-right font-semibold whitespace-nowrap">{{ $formatLmValue($up3Target, $lm->satuan->name ?? '') }}</td>
                                                                        <td class="px-1 py-1 border border-gray-300 text-right font-semibold whitespace-nowrap">{{ $formatLmValue($up3Realisasi, $lm->satuan->name ?? '') }}</td>
                                                                        <td class="px-1 py-1 border border-gray-300 text-right {{ $up3Pencapaian !== null ? 'font-bold ' . $up3BgColor : 'text-center text-gray-400' }} whitespace-nowrap">{{ $up3Pencapaian !== null ? $up3Pencapaian . '%' : '-' }}</td>
                                                                        <td class="px-1 py-1 border border-gray-300 text-center bg-slate-50">{!! $up3TrendIcon !!}</td>
                                                                    @endforeach
                                                                    @php
                                                                        $finalUp3RealBulan = $isPercent ? ($countUp3MingguReal > 0 ? $totalUp3RealisasiBulan / $countUp3MingguReal : 0) : $totalUp3RealisasiBulan;
                                                                        $hasUp3TargetBulan = (round($up3TargetBulanan, 2) > 0);
                                                                        $up3CapaianBulan = $calcCapaian($up3TargetBulanan, $finalUp3RealBulan, $lm->polaritas ?? 'positif');
                                                                        $up3BgCapaianBulan = '';
                                                                        if ($up3CapaianBulan !== null) {
                                                                            $up3BgCapaianBulan = $up3CapaianBulan >= 100 ? 'bg-green-500 text-white font-bold' : 'bg-red-500 text-white font-bold';
                                                                        }
                                                                    @endphp
                                                                    <td class="px-1 py-1 border border-gray-300 text-right font-black text-indigo-900 bg-slate-100 whitespace-nowrap">{{ $formatLmValue($finalUp3RealBulan, $lm->satuan->name ?? '') }}</td>
                                                                    <td class="px-1 py-1 border border-gray-300 text-right {{ $up3CapaianBulan !== null ? 'font-black ' . $up3BgCapaianBulan : 'text-center text-gray-400 font-bold' }} whitespace-nowrap">{{ $up3CapaianBulan !== null ? $up3CapaianBulan . '%' : '-' }}</td>
                                                                </tr>
                                                                @foreach($up3Ulps as $u)
                                                                    @php
                                                                        $ulpTargetBulanan = $matrixTargetBulanan[$lm->id][$u->id] ?? 0;
                                                                        $ulpDefisitBulanLalu = $matrixDefisitBulanLalu[$lm->id][$u->id] ?? 0;
                                                                        $totalUlpRealisasiBulan = 0;
                                                                        $countUlpMingguReal = 0;
                                                                    @endphp
                                                                    <tr class="hover:bg-slate-50 transition-colors ulp-row-rt-{{$lm->id}}-{{$up3->id}} hidden">
                                                                        <td class="px-3 py-1 border border-gray-300 font-medium text-gray-800 whitespace-nowrap sticky left-0 bg-white z-10 pl-6">
                                                                            {{ $u->name }}
                                                                        </td>
                                                                        <td class="px-1 py-1 border border-gray-300 text-right font-medium text-gray-800 bg-white whitespace-nowrap">{{ $formatLmValue($ulpTargetBulanan, $lm->satuan->name ?? '') }}</td>
                                                                        <td class="px-1 py-1 border border-gray-300 text-right font-medium text-amber-800 bg-amber-50/30 whitespace-nowrap">{{ $formatLmValue($ulpDefisitBulanLalu, $lm->satuan->name ?? '') }}</td>
                                                                        @foreach($sesi_wigs_matrix as $sw)
                                                                            @php
                                                                                $target = $matrixTargetPlusCO[$lm->id][$u->id][$sw->id] ?? ($matrixTargets[$lm->id][$u->id][$sw->id] ?? 0);
                                                                                $realisasi = $matrixRealisasi[$lm->id][$u->id][$sw->id] ?? 0;
                                                                                if ($realisasi > 0) {
                                                                                    $totalUlpRealisasiBulan += $realisasi;
                                                                                    $countUlpMingguReal++;
                                                                                }
                                                                                $pencapaian = $calcCapaian($target, $realisasi, $lm->polaritas ?? 'positif');
                                                                                $bgColor = '';
                                                                                if ($pencapaian !== null) {
                                                                                    $bgColor = $pencapaian >= 100 ? 'bg-green-500 text-white' : 'bg-red-500 text-white';
                                                                                }
                                                                                
                                                                                $prevSw = $sesi_wigs_month->where('minggu_ke', $sw->minggu_ke - 1)->first();
                                                                                $prevRealisasi = 0;
                                                                                $trendIcon = '<span class="text-gray-400">-</span>';
                                                                                if ($prevSw) {
                                                                                    $prevRealisasi = $matrixRealisasi[$lm->id][$u->id][$prevSw->id] ?? 0;
                                                                                    if ($realisasi > $prevRealisasi) {
                                                                                        $trendIcon = '<svg class="w-4 h-4 text-green-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>';
                                                                                    } else if ($realisasi < $prevRealisasi) {
                                                                                        $trendIcon = '<svg class="w-4 h-4 text-red-500 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 14l-7 7m0 0l-7-7m7 7V3"></path></svg>';
                                                                                    } else {
                                                                                        $trendIcon = '<svg class="w-4 h-4 text-gray-400 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 12h14"></path></svg>';
                                                                                    }
                                                                                }
                                                                            @endphp
                                                                            <td class="px-1 py-1 border border-gray-300 text-right whitespace-nowrap">{{ $formatLmValue($target, $lm->satuan->name ?? '') }}</td>
                                                                            <td class="px-1 py-1 border border-gray-300 text-right whitespace-nowrap">{{ $formatLmValue($realisasi, $lm->satuan->name ?? '') }}</td>
                                                                            <td class="px-1 py-1 border border-gray-300 text-right {{ $pencapaian !== null ? 'font-bold ' . $bgColor : 'text-center text-gray-400' }} whitespace-nowrap">{{ $pencapaian !== null ? $pencapaian . '%' : '-' }}</td>
                                                                            <td class="px-1 py-1 border border-gray-300 text-center">{!! $trendIcon !!}</td>
                                                                        @endforeach
                                                                        @php
                                                                            $finalUlpRealBulan = $isPercent ? ($countUlpMingguReal > 0 ? $totalUlpRealisasiBulan / $countUlpMingguReal : 0) : $totalUlpRealisasiBulan;
                                                                            $hasUlpTargetBulan = (round($ulpTargetBulanan, 2) > 0);
                                                                            $ulpCapaianBulan = $calcCapaian($ulpTargetBulanan, $finalUlpRealBulan, $lm->polaritas ?? 'positif');
                                                                            $ulpBgCapaianBulan = '';
                                                                            if ($ulpCapaianBulan !== null) {
                                                                                $ulpBgCapaianBulan = $ulpCapaianBulan >= 100 ? 'bg-green-500 text-white' : 'bg-red-500 text-white';
                                                                            }
                                                                        @endphp
                                                                        <td class="px-1 py-1 border border-gray-300 text-right font-medium text-gray-800 bg-white whitespace-nowrap">{{ $formatLmValue($finalUlpRealBulan, $lm->satuan->name ?? '') }}</td>
                                                                        <td class="px-1 py-1 border border-gray-300 text-right {{ $ulpCapaianBulan !== null ? 'font-bold ' . $ulpBgCapaianBulan : 'text-center text-gray-400' }} whitespace-nowrap">{{ $ulpCapaianBulan !== null ? $ulpCapaianBulan . '%' : '-' }}</td>
                                                                    </tr>
                                                                @endforeach
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Menang Kalah Widget -->
                                        <div class="xl:col-span-1 w-full sticky top-6">
                                            <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4" x-data="{ tabRt: 'up3' }">
                                                <h3 class="text-xs font-bold text-gray-900 mb-3 flex items-center">
                                                    <svg class="w-4 h-4 mr-2 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                                                    Menang Kalah LM
                                                </h3>
                                                <div class="flex space-x-1 bg-gray-100/50 p-1 rounded-md mb-3 text-[10px] font-semibold">
                                                    <button @click="tabRt = 'up3'" :class="tabRt === 'up3' ? 'bg-white shadow text-indigo-700' : 'text-gray-500 hover:text-gray-700'" class="flex-1 py-1 rounded-sm transition-all">UP3</button>
                                                    <button @click="tabRt = 'ulp'" :class="tabRt === 'ulp' ? 'bg-white shadow text-indigo-700' : 'text-gray-500 hover:text-gray-700'" class="flex-1 py-1 rounded-sm transition-all">ULP</button>
                                                </div>

                                                <div x-show="tabRt === 'up3'" class="space-y-3">
                                                    <div class="grid grid-cols-2 gap-2 mb-2">
                                                        <div class="bg-green-50 border border-green-100 rounded p-2 text-center">
                                                            <div class="text-xl font-black text-green-600">{{ count($rtMenangKalah[$lm->id]['up3']['menang'] ?? []) }}</div>
                                                            <div class="text-[8px] uppercase font-bold text-green-800">Menang</div>
                                                        </div>
                                                        <div class="bg-red-50 border border-red-100 rounded p-2 text-center">
                                                            <div class="text-xl font-black text-red-600">{{ count($rtMenangKalah[$lm->id]['up3']['kalah'] ?? []) }}</div>
                                                            <div class="text-[8px] uppercase font-bold text-red-800">Kalah</div>
                                                        </div>
                                                    </div>
                                                    <div class="space-y-2 max-h-[250px] overflow-y-auto pr-1 custom-scrollbar">
                                                        @foreach($rtMenangKalah[$lm->id]['up3']['menang'] ?? [] as $item)
                                                            <div class="flex justify-between items-center bg-green-50/50 border border-green-100 px-2 py-1 rounded">
                                                                <span class="text-[10px] font-bold text-gray-800">{{ $item['name'] }}</span>
                                                                <span class="text-[10px] font-black text-green-600">{{ $item['score'] }}%</span>
                                                            </div>
                                                        @endforeach
                                                        @foreach($rtMenangKalah[$lm->id]['up3']['kalah'] ?? [] as $item)
                                                            <div class="flex justify-between items-center bg-red-50/50 border border-red-100 px-2 py-1 rounded">
                                                                <span class="text-[10px] font-bold text-gray-800">{{ $item['name'] }}</span>
                                                                <span class="text-[10px] font-black text-red-600">{{ $item['score'] }}%</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>

                                                <div x-show="tabRt === 'ulp'" class="space-y-3" style="display: none;">
                                                    <div class="grid grid-cols-2 gap-2 mb-2">
                                                        <div class="bg-green-50 border border-green-100 rounded p-2 text-center">
                                                            <div class="text-xl font-black text-green-600">{{ count($rtMenangKalah[$lm->id]['ulp']['menang'] ?? []) }}</div>
                                                            <div class="text-[8px] uppercase font-bold text-green-800">Menang</div>
                                                        </div>
                                                        <div class="bg-red-50 border border-red-100 rounded p-2 text-center">
                                                            <div class="text-xl font-black text-red-600">{{ count($rtMenangKalah[$lm->id]['ulp']['kalah'] ?? []) }}</div>
                                                            <div class="text-[8px] uppercase font-bold text-red-800">Kalah</div>
                                                        </div>
                                                    </div>
                                                    <div class="space-y-2 max-h-[250px] overflow-y-auto pr-1 custom-scrollbar">
                                                        @foreach($rtMenangKalah[$lm->id]['ulp']['menang'] ?? [] as $item)
                                                            <div class="flex justify-between items-center bg-green-50/50 border border-green-100 px-2 py-1 rounded">
                                                                <span class="text-[10px] font-bold text-gray-800">{{ $item['name'] }}</span>
                                                                <span class="text-[10px] font-black text-green-600">{{ $item['score'] }}%</span>
                                                            </div>
                                                        @endforeach
                                                        @foreach($rtMenangKalah[$lm->id]['ulp']['kalah'] ?? [] as $item)
                                                            <div class="flex justify-between items-center bg-red-50/50 border border-red-100 px-2 py-1 rounded">
                                                                <span class="text-[10px] font-bold text-gray-800">{{ $item['name'] }}</span>
                                                                <span class="text-[10px] font-black text-red-600">{{ $item['score'] }}%</span>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div> <!-- Close x-show div -->
                                @endforeach
                        @endif
                    @endforeach
                </div>
                @endif
            </div>

            <!-- End of Combined Map & Matrix Widget -->
            
        </div>
    </div>

    </div>
    <script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.0.0"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Setup Trend Chart
            const trendData = @json($trendData);
            const ctx = document.getElementById('trendChart').getContext('2d');
            
            // Register datalabels plugin
            Chart.register(ChartDataLabels);
            
            // Generate datasets
            const wigDatasets = [];
            const colors = [
                '#3b82f6', '#ef4444', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899', '#14b8a6', '#f43f5e'
            ];
            let colorIndex = 0;

            // Add WIG Progresses (Thick lines)
            Object.values(trendData.wig_progress).forEach(wig => {
                wigDatasets.push({
                    label: wig.name,
                    data: wig.data,
                    borderColor: colors[colorIndex % colors.length],
                    backgroundColor: colors[colorIndex % colors.length] + '33',
                    borderWidth: 4,
                    tension: 0.3,
                    fill: false
                });
                colorIndex++;
            });

            const chart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: trendData.labels,
                    datasets: wigDatasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    layout: {
                        padding: {
                            top: 20
                        }
                    },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                usePointStyle: true,
                                padding: 20
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.dataset.label + ': ' + context.parsed.y + '%';
                                }
                            }
                        },
                        datalabels: {
                            align: 'top',
                            anchor: 'end',
                            formatter: function(value) {
                                return value + '%';
                            },
                            font: {
                                weight: 'bold',
                                size: 10
                            },
                            color: function(context) {
                                return context.dataset.borderColor;
                            },
                            backgroundColor: 'rgba(255, 255, 255, 0.7)',
                            borderRadius: 4,
                            padding: 2
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return value + '%';
                                }
                            }
                        }
                    }
                }
            });

        });

        // Alpine Map Controller
        function mapController(wigs, dynamicMapData) {
            return {
                wigs: wigs,
                dynamicMapData: dynamicMapData,
                selectedWig: null,
                currentLms: [],
                selectedLm: null,
                mapLevel: 'up3', // 'ulp' or 'up3'
                map: null,
                markers: [],

                init() {
                    // Initialize Leaflet Map (Centered around Bandung, West Java)
                    this.map = L.map('map').setView([-6.9147, 107.6098], 8);

                    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
                        subdomains: 'abc',
                        maxZoom: 20
                    }).addTo(this.map);
                    
                    // Prevent grey boxes by forcing size recalculation
                    setTimeout(() => {
                        this.map.invalidateSize();
                    }, 500);

                    if (this.wigs.length > 0) {
                        this.selectWig(this.wigs[0].id);
                    }
                },

                selectWig(wigId) {
                    this.selectedWig = wigId;
                    let wig = this.wigs.find(w => w.id === wigId);
                    let rawLms = wig ? (wig.master_lms || []) : [];
                    this.currentLms = rawLms.slice().sort((a, b) => {
                        const numA = parseInt((a.judul_lm.match(/LM-?(\d+)/i) || [0, 999])[1]);
                        const numB = parseInt((b.judul_lm.match(/LM-?(\d+)/i) || [0, 999])[1]);
                        return numA - numB;
                    });
                    
                    if (this.currentLms.length > 0) {
                        this.selectLm(this.currentLms[0].id);
                    } else {
                        this.selectedLm = null;
                        this.updateMap();
                    }

                    // this.fetchHeatmap();
                },

                loadingHeatmap: false,
                heatmapHtml: '',
                fetchHeatmap() {
                    if (!this.selectedWig) return;
                    this.loadingHeatmap = true;
                    this.heatmapHtml = '<div class="text-center py-4"><div class="animate-spin rounded-full h-8 w-8 border-b-2 border-indigo-600 mx-auto"></div></div>';
                    fetch(`/laporan-bulanan/preview?jenis=dashboard_heatmap&tahun={{ $tahun }}&bulan={{ $bulan }}&wig_id=${this.selectedWig}&_t=${new Date().getTime()}`)
                        .then(res => res.json())
                        .then(data => {
                            this.heatmapHtml = data.html;
                            this.loadingHeatmap = false;
                        })
                        .catch(err => {
                            console.error('Error fetching heatmap:', err);
                            this.loadingHeatmap = false;
                        });
                },

                selectLm(lmId) {
                    this.selectedLm = lmId;
                    this.updateMap();
                },
                
                setMapLevel(level) {
                    this.mapLevel = level;
                    this.updateMap();
                },

                updateMap() {
                    // Clear existing markers
                    this.markers.forEach(marker => this.map.removeLayer(marker));
                    this.markers = [];

                    if (!this.selectedLm || !this.dynamicMapData[this.selectedLm] || !this.dynamicMapData[this.selectedLm][this.mapLevel]) return;

                    let lmData = this.dynamicMapData[this.selectedLm][this.mapLevel];

                    lmData.forEach(loc => {
                        var color = '#ef4444'; // Merah (< 95%)
                        if (loc.progress >= 100) {
                            color = '#22c55e'; // Hijau (>= 100%)
                        } else if (loc.progress >= 95) {
                            color = '#eab308'; // Kuning (95% - 99.99%)
                        }
                        
                        var markerHtmlStyles = `
                            background-color: ${color};
                            width: 2rem;
                            height: 2rem;
                            display: block;
                            left: -1rem;
                            top: -1rem;
                            position: relative;
                            border-radius: 3rem 3rem 0;
                            transform: rotate(45deg);
                            border: 1px solid #FFFFFF;
                            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
                        `;

                        var icon = L.divIcon({
                            className: "custom-pin",
                            iconAnchor: [0, 24],
                            labelAnchor: [-6, 0],
                            popupAnchor: [0, -36],
                            html: `<span style="${markerHtmlStyles}"></span>`
                        });

                        var marker = L.marker([loc.lat, loc.lng], {icon: icon})
                            .addTo(this.map)
                            .bindPopup(`<b>${loc.name}</b><br>Performa: ${loc.progress}%`);
                            
                        this.markers.push(marker);
                    });
                }
            }
        }
    </script>
    <script>
        function toggleUlpsRt(id) {
            const rows = document.querySelectorAll('.ulp-row-rt-' + id);
            const icon = document.getElementById('icon-rt-' + id);
            let isHidden = false;
            rows.forEach(r => {
                if (r.classList.contains('hidden')) {
                    r.classList.remove('hidden');
                    isHidden = true;
                } else {
                    r.classList.add('hidden');
                }
            });
            if (icon) {
                if (isHidden) {
                    icon.classList.add('rotate-180');
                } else {
                    icon.classList.remove('rotate-180');
                }
            }
        }
    </script>
</x-app-layout>

