<x-layouts.app title="Attendance · Nexora Tutor">
    <div x-data="attendanceScanner({ scanUrl: @js(route('attendance.scan')), markUrl: @js(route('attendance.store')), recent: @js($recent) })">

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-navy-900">Attendance</h1>
                <p class="mt-1 text-navy-500">Scan the card with the camera or a USB scanner, or type the number.</p>
            </div>
            <a href="{{ route('settings.edit') }}" class="text-sm font-semibold text-brand-700 hover:underline">Time &amp; voice settings &rarr;</a>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-5">
            <div class="space-y-6 lg:col-span-3">

                {{-- Scanner --}}
                <section class="panel overflow-hidden">
                    {{-- Camera --}}
                    <div class="relative aspect-video bg-navy-950" x-show="camera" x-cloak>
                        <video x-ref="video" class="h-full w-full object-cover" playsinline muted></video>
                        <canvas x-ref="canvas" class="hidden"></canvas>
                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div class="h-48 w-48 rounded-3xl border-4 border-brand-400 shadow-[0_0_0_9999px_rgba(11,34,54,0.45)]"></div>
                        </div>
                        <div x-show="busy" class="absolute inset-0 flex items-center justify-center bg-navy-950/30">
                            <span class="h-10 w-10 animate-spin rounded-full border-4 border-white border-t-transparent"></span>
                        </div>
                        <button type="button" @click="stopCamera()" class="absolute top-3 right-3 rounded-xl bg-white/90 px-3 py-1.5 text-sm font-semibold text-navy-900 hover:bg-white">Stop camera</button>
                    </div>

                    <div class="p-5">
                        <form @submit.prevent="submitTyped()" class="flex gap-2">
                            <div class="relative flex-1">
                                <svg class="absolute top-3.5 left-3.5 h-5 w-5 text-navy-500" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2M7 12h10"/></svg>
                                <input x-ref="box" x-model="typed" autocomplete="off" autofocus
                                       placeholder="Scan with the USB scanner or type ST001"
                                       class="block w-full rounded-xl border-0 bg-surface py-3 pr-3 pl-11 font-mono text-lg font-semibold uppercase tracking-wide ring-1 ring-navy-100 placeholder:font-sans placeholder:text-base placeholder:font-normal placeholder:normal-case placeholder:tracking-normal focus:bg-white focus:ring-2 focus:ring-brand-500">
                            </div>
                            <button class="btn-dark" :disabled="busy">Check</button>
                        </form>
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <button type="button" x-show="!camera" @click="startCamera()" class="btn-primary">
                                <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M23 7l-7 5 7 5zM1 5h15v14H1z"/></svg>
                                Use the camera
                            </button>
                            <span class="text-xs text-navy-500">The box stays ready: a USB scanner works without clicking.</span>
                        </div>
                        <p x-show="cameraError" x-cloak class="mt-3 text-sm text-red-600" x-text="cameraError"></p>
                    </div>
                </section>

                {{-- Error --}}
                <div x-show="error" x-cloak x-transition class="flex items-start gap-3 rounded-3xl bg-red-50 p-5 ring-1 ring-red-200">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-red-100 text-red-600">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </span>
                    <p class="pt-2 font-semibold text-red-800" x-text="error"></p>
                </div>

                {{-- Result --}}
                <template x-if="result">
                    <section class="panel p-5" x-transition>
                        <div class="flex items-center gap-4">
                            <template x-if="result.student.photo"><img :src="result.student.photo" alt="" class="h-16 w-16 rounded-2xl object-cover"></template>
                            <template x-if="!result.student.photo">
                                <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-brand-100 text-2xl font-bold text-brand-700"
                                      x-text="(result.student.initial_name.replace(/^([A-Za-z]\.\s*)+/, '') || result.student.initial_name)[0]"></span>
                            </template>
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-xl font-bold tracking-tight" x-text="result.student.initial_name"></p>
                                <p class="text-sm text-navy-500">
                                    <span class="font-mono font-semibold" x-text="result.student.card_number"></span>
                                    <span x-show="result.student.grade" x-text="' · Grade ' + result.student.grade"></span>
                                </p>
                            </div>
                        </div>

                        <div class="mt-4 space-y-2">
                            <template x-for="c in result.classes" :key="c.session.id">
                                <button type="button" @click="mark(c)"
                                        class="flex w-full items-center gap-4 rounded-2xl p-4 text-left ring-1 transition"
                                        :class="status(c)[1] + (status(c)[2] === 'pick' ? ' hover:bg-brand-50 ring-2' : ' cursor-default')">
                                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl"
                                          :class="{ 'bg-emerald-500 text-white': status(c)[2] === 'ok', 'bg-sky-500 text-white': status(c)[2] === 'again', 'bg-navy-100 text-navy-500': status(c)[2] === 'closed', 'bg-brand-600 text-white': status(c)[2] === 'pick' }">
                                        <svg x-show="status(c)[2] === 'ok' || status(c)[2] === 'again'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                                        <svg x-show="status(c)[2] === 'closed'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z"/></svg>
                                        <svg x-show="status(c)[2] === 'pick'" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate font-semibold" x-text="c.session.class_name + ' · ' + c.session.category_name"></span>
                                        <span class="text-sm opacity-80">
                                            <span x-text="time(c.session.start_time) + ' – ' + time(c.session.end_time)"></span>
                                            <span x-show="c.enrollment?.free_card"> · Free card</span>
                                            <span x-show="!c.enrollment?.free_card && c.enrollment?.fee_option_name" x-text="' · ' + c.enrollment?.fee_option_name"></span>
                                            <span x-show="count(c) !== null && count(c) !== undefined" x-text="' · This month: ' + count(c)"></span>
                                        </span>
                                        <span x-show="c.fee && !c.fee.free" class="mt-1 block text-xs font-bold" :class="c.fee?.paid ? 'text-emerald-700' : 'text-red-600'"
                                              x-text="(c.fee?.paid ? '✓ ' : '⚠ ') + c.fee?.label + (c.fee?.paid ? '' : ' · ' + 'Rs. ' + Number(c.fee?.amount || 0).toFixed(2))"></span>
                                    </span>
                                    <span class="text-sm font-bold" x-text="status(c)[0]"></span>
                                </button>
                            </template>
                        </div>
                    </section>
                </template>

                <template x-if="!result && !error && !busy">
                    <div class="panel p-10 text-center">
                        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-brand-50 text-2xl">🪪</div>
                        <p class="mt-4 font-semibold">Ready to scan</p>
                        <p class="mt-1 text-sm text-navy-500">Show the student's card.</p>
                    </div>
                </template>
            </div>

            {{-- Today --}}
            <aside class="lg:col-span-2">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-lg font-semibold">Today</h2>
                    <span class="chip bg-emerald-50 text-emerald-700" x-text="recent.length + ' present'"></span>
                </div>
                <div class="panel">
                    <template x-if="recent.length === 0">
                        <p class="p-6 text-sm text-navy-500">No one marked yet today.</p>
                    </template>
                    <ul class="max-h-[32rem] divide-y divide-navy-50 overflow-y-auto">
                        <template x-for="r in recent" :key="r.id">
                            <li class="flex items-center gap-3 px-4 py-3">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold" x-text="r.name"></span>
                                    <span class="block truncate text-xs text-navy-500" x-text="r.class"></span>
                                </span>
                                <span class="text-xs font-medium text-navy-500" x-text="r.time"></span>
                            </li>
                        </template>
                    </ul>
                </div>
            </aside>
        </div>
    </div>
</x-layouts.app>
