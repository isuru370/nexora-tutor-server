<?php

namespace App\Console\Commands;

use App\Models\Admission;
use App\Models\Attendance;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\Tenant;
use App\Models\TutorClass;
use App\Models\User;
use App\Services\Cards\CardReplaceService;
use App\Services\Cards\CardService;
use App\Services\Classes\ClassService;
use App\Services\Enrollments\EnrollmentService;
use App\Services\Payments\ClassFeeService;
use App\Services\Payments\ReceiptService;
use App\Services\Schedule\CloseClassDays;
use App\Services\Schedule\ScheduleService;
use App\Services\Students\StudentService;
use App\Support\Phone;
use App\Support\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Demo tutor with a year of data, to try everything:
 *
 *   php artisan nexora:demo 0771234567 --fresh
 *
 * --fresh empties the database first (only the super admin is put back).
 * Then: "Success Academy" (log in with the number given), 10 classes from
 * April, 50 students in 1-3 classes each, admissions, attendance on every
 * class day up to today, class fees (most paid, some not, a few in advance),
 * cancelled days, completed days, a few cancelled receipts, card
 * replacements and monthly expenses.
 */
class DemoData extends Command
{
    protected $signature = 'nexora:demo {mobile : The demo tutor logs in with this number} {--fresh : Empty the database first} {--from=2026-04 : First month}';

    protected $description = 'Make a demo tutor with a year of classes, students, attendance and payments';

    private const NAMES = [
        'Kavindu Perera', 'Nethmi Silva', 'Sahan Fernando', 'Dilini Jayasekara', 'Ravindu Gunawardena', 'Hasini Wickramasinghe',
        'Tharindu Bandara', 'Ishara Rathnayake', 'Lahiru Senanayake', 'Amaya Dissanayake', 'Chamod Herath', 'Sanduni Ekanayake',
        'Pasindu Weerasinghe', 'Oshadi Karunaratne', 'Dinuka Rajapaksha', 'Hiruni Abeysekara', 'Yasiru Samarasinghe', 'Tharushi Liyanage',
        'Kasun Jayawardena', 'Nadeesha Kumari', 'Sachin Madushanka', 'Dulmini Hettiarachchi', 'Ruwan Pathirana', 'Imesha Nanayakkara',
        'Vihanga De Silva', 'Senuri Amarasinghe', 'Akila Wijesinghe', 'Methmi Ranasinghe', 'Janith Kumara', 'Piumi Wanigasekara',
        'Buddhika Dias', 'Sewwandi Mendis', 'Hasitha Gamage', 'Rashmi Peiris', 'Dasun Shanaka', 'Kaveesha Munasinghe',
        'Supun Lakmal', 'Anjali Gunasekara', 'Nimesh Udayanga', 'Thilini Hewage', 'Ashen Bandaranayake', 'Chathuri Jayasinghe',
        'Malith Dananjaya', 'Gayani Sandamali', 'Kalana Perera', 'Nipuni Edirisinghe', 'Sithum Wickramaratne', 'Hansika Ariyaratne',
        'Lakshan Senevirathne', 'Upeksha Rodrigo',
    ];

    private const SCHOOLS = ['Royal College', 'Ananda College', 'Visakha Vidyalaya', 'Nalanda College', 'Devi Balika Vidyalaya', 'Maris Stella College', 'St. Thomas\' College'];

    /** [class, grade, subject, [[category, fee type, day, start, end, hall, fees]]] */
    private const CLASSES = [
        ['Grade 6 Maths', '6', 'Mathematics', [['Theory', 'monthly', 6, '08:00', '10:00', 'Hall A', [['Normal', 1500], ['Sibling discount', 1000]]]]],
        ['Grade 7 Science', '7', 'Science', [['Theory', 'monthly', 7, '08:00', '10:00', 'Hall B', [['Normal', 1500]]]]],
        ['Grade 8 English', '8', 'English', [['Theory', 'monthly', 3, '15:00', '17:00', 'Hall A', [['Normal', 1800], ['Half', 900]]]]],
        ['Grade 9 Maths', '9', 'Mathematics', [['Theory', 'monthly', 6, '10:30', '12:30', 'Hall A', [['Normal', 2000]]], ['Paper class', 'weekly', 2, '16:00', '18:00', 'Hall B', [['Per day', 400]]]]],
        ['Grade 10 Science', '10', 'Science', [['Theory', 'monthly', 7, '10:30', '12:30', 'Hall B', [['Normal', 2200], ['Half', 1100]]], ['Revision', 'monthly', 4, '15:00', '17:00', 'Hall A', [['Normal', 1500]]]]],
        ['Grade 11 Maths', '11', 'Mathematics', [['Theory', 'monthly', 6, '13:30', '16:30', 'Hall A', [['Normal', 2500], ['50% discount', 1250]]], ['Paper class', 'weekly', 5, '16:00', '18:00', 'Hall A', [['Per day', 500]]]]],
        ['Grade 11 Science', '11', 'Science', [['Theory', 'monthly', 7, '13:30', '16:30', 'Hall B', [['Normal', 2500]]], ['Revision', 'monthly', 1, '16:00', '18:00', 'Hall B', [['Normal', 1500]]]]],
        ['Grade 11 English', '11', 'English', [['Theory', 'monthly', 3, '17:30', '19:30', 'Hall A', [['Normal', 2000]]]]],
        ['A/L Accounting 2027', '13', 'Accounting', [['Theory', 'monthly', 6, '17:00', '20:00', 'Main hall', [['Normal', 3000], ['Half', 1500]]], ['Revision', 'monthly', 7, '17:00', '20:00', 'Main hall', [['Normal', 2500]]]]],
        ['A/L Business Studies 2028', '12', 'Business Studies', [['Theory', 'monthly', 2, '18:00', '20:00', 'Main hall', [['Normal', 2800]]]]],
    ];

    /** Payments to make, in time order (so receipt numbers go with the dates) */
    private array $jobs = [];

    private CarbonImmutable $realNow;

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Demo data is for testing only. It is not allowed on the live server (APP_ENV=production).');

            return 1;
        }

        $mobile = Phone::normalize($this->argument('mobile'));
        if (! $mobile) {
            $this->error('Give a Sri Lankan mobile number, e.g. 0771234567.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            if (app()->isProduction() && ! $this->confirm('This deletes EVERYTHING in the database. Go on?')) {
                return self::FAILURE;
            }
            $this->call('migrate:fresh', ['--force' => true]);
            $this->call('db:seed', ['--force' => true]);
        }

        if (User::query()->where('mobile', $mobile)->exists()) {
            $this->error("{$mobile} already has an account. Use --fresh or another number.");

            return self::FAILURE;
        }

        mt_srand(2026);
        $realNow = $this->realNow = CarbonImmutable::now();
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $this->option('from').'-01 08:00', $tz);
        $today = $realNow->setTimezone($tz)->startOfDay();

        try {
            $this->at($start->subDays(3));
            [$tenant, $owner] = $this->tutor($mobile);

            $this->info('Classes ...');
            $categories = $this->classes();

            $this->info('Students, admissions and classes ...');
            $students = $this->students($tenant, $owner, $categories, $start, $today);

            $this->info('Class days and attendance (this takes a little time) ...');
            $this->attendance($owner, $start, $today);

            $this->info('Class fees, card replacements ...');
            $this->fees($students, $owner, $today);
            $this->cardJobs($students, $owner, $start);
            $this->runJobs();

            $this->info('Cancelled receipts, expenses ...');
            $this->extras($owner, $start, $today);

            $this->at($realNow);
            $done = app(CloseClassDays::class)->run($realNow);
            $this->info("Closed class days: {$done['completed']} completed, {$done['cancelled']} with no attendance.");
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        $this->newLine();
        $this->info("Done. Log in with {$mobile} (Success Academy).");
        $this->table(['', 'Count'], [
            ['Classes', TutorClass::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count()],
            ['Students', Student::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count()],
            ['Enrollments', Enrollment::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count()],
            ['Class days', ClassSession::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count()],
            ['Attendance', Attendance::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count()],
            ['Receipts', Receipt::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count()],
            ['Expenses', Expense::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count()],
        ]);

        return self::SUCCESS;
    }

    /** "Now" for everything the services save */
    private function at(CarbonImmutable $time): void
    {
        Carbon::setTestNow(Carbon::instance($time->toDateTime()));
        CarbonImmutable::setTestNow($time);
    }

    private function tutor(string $mobile): array
    {
        $tenant = Tenant::create(['name' => 'Success Academy']);
        $tenant->forceFill([
            'status' => Tenant::APPROVED, 'approved_at' => now(), 'profile_completed_at' => now(),
            'print_receipts' => true, 'payment_no_attendance' => true,
            'attendance_before_minutes' => 60, 'attendance_after_minutes' => 30,
        ])->save();
        $tenant->forceFill(['subject' => 'Mathematics & Science', 'address' => 'No. 12, Main Street, Mirigama'])->save();

        $owner = User::create(['tenant_id' => $tenant->id, 'mobile' => $mobile, 'name' => 'Sampath Perera']);
        $owner->forceFill(['role' => User::ROLE_OWNER])->save();
        app(TenantContext::class)->set($tenant);

        $cards = app(CardService::class);
        $prefix = 'SA';
        for ($i = 2; Tenant::query()->where('card_prefix', $prefix)->exists(); $i++) {
            $prefix = 'SA'.$i;
        }
        $cards->setPrefix($tenant, $prefix);
        $cards->issue($tenant, 70);

        foreach ([
            ['Student Register Admission', 1000, Admission::NEW_STUDENT, 0],
            ['Offer Registration', 0, Admission::NEW_STUDENT, 1],
            ['Card replace fee', 300, Admission::CARD_REPLACE, 2],
        ] as [$name, $amount, $type, $order]) {
            Admission::create(['name' => $name, 'amount' => $amount, 'type' => $type, 'is_active' => true, 'sort_order' => $order]);
        }

        return [$tenant->fresh(), $owner];
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\ClassCategory> with tutorClass + feeOptions */
    private function classes()
    {
        $service = app(ClassService::class);
        $from = $this->option('from');
        $to = CarbonImmutable::createFromFormat('Y-m', $from)->addMonths(11)->format('Y-m');

        foreach (self::CLASSES as [$name, $grade, $subject, $cats]) {
            $service->create([
                'name' => $name, 'grade' => $grade, 'subject' => $subject,
                'categories' => array_map(fn ($c) => [
                    'name' => $c[0], 'fee_type' => $c[1], 'start_month' => $from, 'end_month' => $to,
                    'schedules' => [['day_of_week' => $c[2], 'start_time' => $c[3], 'end_time' => $c[4], 'hall' => $c[5]]],
                    'fee_options' => array_map(fn ($f) => ['name' => $f[0], 'amount' => $f[1]], $c[6]),
                ], $cats),
            ]);
        }

        return \App\Models\ClassCategory::query()->with('tutorClass.grade', 'feeOptions')->get();
    }

    private function students(Tenant $tenant, User $owner, $categories, CarbonImmutable $start, CarbonImmutable $today): array
    {
        $studentService = app(StudentService::class);
        $enrollments = app(EnrollmentService::class);
        $receipts = app(ReceiptService::class);
        $admissions = Admission::query()->where('type', Admission::NEW_STUDENT)->orderBy('sort_order')->get();
        $grades = $categories->map(fn ($c) => $c->tutorClass->grade?->name)->filter()->unique()->values();
        $daysToJoin = max(1, (int) $start->diffInDays($today->subDays(20)));

        // Most joined in April-May, the rest later (in date order)
        $dates = [];
        foreach (self::NAMES as $i => $full) {
            $dates[] = $start->addDays($i < 30 ? mt_rand(0, min(45, $daysToJoin)) : mt_rand(min(46, $daysToJoin), $daysToJoin))->setTime(mt_rand(8, 18), mt_rand(0, 59));
        }
        sort($dates);

        $out = [];
        foreach (self::NAMES as $i => $full) {
            $joined = $dates[$i];
            $this->at($joined);

            [$first, $last] = explode(' ', $full, 2);
            $grade = $grades[$i % $grades->count()];
            $student = $studentService->create([
                'client_uuid' => (string) Str::uuid(),
                'card_number' => app(CardService::class)->number($tenant->card_prefix, $i + 1),
                'initial_name' => strtoupper($first[0]).'. '.$last,
                'full_name' => $full,
                'gender' => in_array(substr($first, -1), ['i', 'a'], true) && ! in_array($first, ['Ashen', 'Akila'], true) ? 'female' : 'male',
                'grade' => $grade,
                'guardian_mobile' => '9477'.str_pad((string) (1000000 + $i * 7919), 7, '0', STR_PAD_LEFT),
                'whatsapp_mobile' => '9471'.str_pad((string) (2000000 + $i * 6007), 7, '0', STR_PAD_LEFT),
                'school' => self::SCHOOLS[$i % count(self::SCHOOLS)],
                'birthday' => (2026 - 5 - (int) $grade).'-'.str_pad((string) mt_rand(1, 12), 2, '0', STR_PAD_LEFT).'-'.str_pad((string) mt_rand(1, 28), 2, '0', STR_PAD_LEFT),
                'address' => mt_rand(1, 200).', Temple Road, Mirigama',
            ]);

            // Classes: 1-3 categories, mostly of the student's grade
            $mine = $categories->filter(fn ($c) => $c->tutorClass->grade?->name === $grade)->shuffle()->values();
            $others = $categories->reject(fn ($c) => $c->tutorClass->grade?->name === $grade)->shuffle()->values();
            $pick = $mine->take(mt_rand(1, max(1, min(2, $mine->count()))));
            if ($pick->count() < 2 && mt_rand(1, 100) <= 55) {
                $pick->push($others->first());
            }
            if (mt_rand(1, 100) <= 20 && $others->count() > 1) {
                $pick->push($others[1]);
            }

            foreach ($pick->unique('id') as $cat) {
                $free = mt_rand(1, 100) <= 5;
                $option = $cat->feeOptions->count() > 1 && mt_rand(1, 100) <= 20 ? $cat->feeOptions[1] : $cat->feeOptions->first();
                $enrollments->enroll($student, $cat->id, $free ? null : $option->id, $free, (string) Str::uuid(), $owner);
            }

            // Admission: most pay when they join, a few take the offer, some not yet
            $roll = mt_rand(1, 100);
            if ($roll <= 88) {
                $id = $roll <= 80 ? $admissions[0]->id : $admissions[1]->id;
                $this->jobs[] = [$joined->addMinutes(5), fn () => $receipts->payAdmissions($student, [['admission_id' => $id]], (string) Str::uuid(), $owner)];
            }

            $out[] = $student;
        }

        return $out;
    }

    /** Every class day from April to today: who came (bulk, fast), a few days cancelled */
    private function attendance(User $owner, CarbonImmutable $start, CarbonImmutable $today): void
    {
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $schedule = app(ScheduleService::class);

        // Each student comes at his own rate (60% - 98%)
        $rate = Student::query()->pluck('id')->mapWithKeys(fn ($id) => [$id => mt_rand(60, 98)]);
        $enrollments = Enrollment::query()->get()->groupBy('class_category_id');

        $sessions = ClassSession::query()
            ->whereOnDay('date', '>=', $start->toDateString())
            ->whereOnDay('date', '<=', $today->toDateString())
            ->orderBy('date')->orderBy('start_time')
            ->get();

        $bar = $this->output->createProgressBar($sessions->count());
        $rows = [];
        foreach ($sessions as $s) {
            $bar->advance();
            $begin = CarbonImmutable::parse($s->date->toDateString().' '.substr($s->start_time, 0, 5), $tz);

            // Classes that have not started yet stay open
            if ($begin->gt($this->realNow)) {
                continue;
            }

            // About 4% cancelled by the tutor (a reason, the day before)
            if (mt_rand(1, 100) <= 4) {
                $this->at($begin->subDay());
                $schedule->cancel($s->id, ['Teacher is not well', 'Exam week', 'Public holiday', 'Hall not available'][mt_rand(0, 3)]);

                continue;
            }

            // About 2% nobody came (closes as "No attendance")
            if (mt_rand(1, 100) <= 2) {
                continue;
            }

            foreach ($enrollments->get($s->class_category_id, collect()) as $e) {
                if ($e->created_at->copy()->setTimezone($tz)->toDateString() > $s->date->toDateString() || mt_rand(1, 100) > $rate[$e->student_id]) {
                    continue;
                }
                $rows[] = [
                    'tenant_id' => $s->tenant_id,
                    'client_uuid' => (string) Str::uuid(),
                    'student_id' => $e->student_id,
                    'class_session_id' => $s->id,
                    'tutor_class_id' => $s->tutor_class_id,
                    'class_category_id' => $s->class_category_id,
                    'enrollment_id' => $e->id,
                    'marked_at' => $begin->subMinutes(mt_rand(-20, 30))->utc(),
                    'method' => mt_rand(1, 100) <= 90 ? 'qr' : 'manual',
                    'offline' => mt_rand(1, 100) <= 5,
                    'marked_by' => $owner->id,
                    'created_at' => $begin->utc(),
                    'updated_at' => $begin->utc(),
                ];
            }

            if (count($rows) >= 500) {
                Attendance::query()->insert($rows);
                $rows = [];
            }
        }
        if ($rows) {
            Attendance::query()->insert($rows);
        }
        $bar->finish();
        $this->newLine();
    }

    /** Class fees: past months mostly paid, this month about half, a few in advance */
    private function fees(array $students, User $owner, CarbonImmutable $today): void
    {
        $fees = app(ClassFeeService::class);
        $tz = config('services.nexora.timezone', 'Asia/Colombo');
        $current = $today->format('Y-m');
        $methods = ['cash', 'cash', 'cash', 'cash', 'cash', 'cash', 'bank_transfer', 'bank_transfer', 'online', 'card'];

        foreach ($students as $student) {
            $careless = mt_rand(1, 100) <= 15;     // these often pay late / not at all
            $this->at($today->setTime(12, 0));
            $status = $fees->status($student, CarbonImmutable::now());

            foreach ($status as $row) {
                if ($row['free_card']) {
                    continue;
                }

                if ($row['fee_type'] === 'monthly') {
                    foreach ($row['months'] as $m) {
                        if ($m['status'] === 'no_attendance') {
                            continue;
                        }
                        $chance = match (true) {
                            $m['month'] < $current => $careless ? 55 : 95,
                            $m['month'] === $current => $careless ? 20 : 60,
                            $m['month'] === CarbonImmutable::createFromFormat('Y-m', $current)->addMonth()->format('Y-m') => 8,   // advance
                            default => 0,
                        };
                        if (mt_rand(1, 100) > $chance) {
                            continue;
                        }
                        // Paid in the first two weeks of that month (advance: today)
                        $monthStart = CarbonImmutable::createFromFormat('Y-m-d H:i', $m['month'].'-01 09:00', $tz);
                        $paidAt = $m['month'] > $current ? $today->setTime(10, 0) : $monthStart->addDays(mt_rand(0, 14))->setTime(mt_rand(8, 19), mt_rand(0, 59));
                        if ($paidAt->gt($today->setTime(23, 0))) {
                            $paidAt = $today->setTime(9, 30);
                        }
                        $joined = CarbonImmutable::parse($student->created_at)->addHour();
                        $paidAt = $paidAt->lt($joined) ? $joined : $paidAt;
                        $method = $methods[mt_rand(0, 9)];
                        $item = ['enrollment_id' => $row['enrollment_id'], 'month' => $m['month'], 'tute' => mt_rand(1, 100) <= 70];
                        $ref = $method === 'cash' ? null : 'REF'.mt_rand(10000, 99999);
                        $this->jobs[] = [$paidAt, fn () => $fees->pay($student, [$item], $method, $ref, (string) Str::uuid(), $owner)];
                    }
                } else {
                    foreach ($row['days'] as $d) {
                        if (mt_rand(1, 100) > ($careless ? 60 : 92)) {
                            continue;
                        }
                        $item = ['enrollment_id' => $row['enrollment_id'], 'session_id' => $d['session_id']];
                        $this->jobs[] = [CarbonImmutable::createFromFormat('Y-m-d H:i', $d['date'].' 18:05', $tz), fn () => $fees->pay($student, [$item], 'cash', null, (string) Str::uuid(), $owner)];
                    }
                }
            }
        }
    }

    /** 3 cards replaced (2 paid, 1 free) */
    private function cardJobs(array $students, User $owner, CarbonImmutable $start): void
    {
        $cardFee = Admission::query()->where('type', Admission::CARD_REPLACE)->value('id');
        $prefix = Tenant::query()->find($owner->tenant_id)->card_prefix;
        $next = count($students) + 1;

        foreach (array_slice($students, 5, 3) as $i => $student) {
            $new = app(CardService::class)->number($prefix, $next + $i);
            $this->jobs[] = [$start->addMonths(3 + $i)->setTime(10, 0), function () use ($student, $new, $i, $cardFee, $owner) {
                $student->refresh();
                app(CardReplaceService::class)->replace($student->card_number, $new, ['lost', 'damaged', 'stolen'][$i], null, $i < 2 ? [$cardFee] : [], (string) Str::uuid(), $owner);
            }];
        }
    }

    private function runJobs(): void
    {
        usort($this->jobs, fn ($a, $b) => $a[0] <=> $b[0]);
        $bar = $this->output->createProgressBar(count($this->jobs));
        foreach ($this->jobs as [$time, $job]) {
            if ($time->gt($this->realNow)) {
                continue;               // nothing in the future
            }
            $this->at($time);
            $job();
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
        $this->jobs = [];
    }

    private function extras(User $owner, CarbonImmutable $start, CarbonImmutable $today): void
    {
        // 3 receipts cancelled by mistake
        foreach (Receipt::query()->inRandomOrder()->limit(3)->get() as $r) {
            $this->at(CarbonImmutable::parse($r->paid_at)->addHour());
            app(ReceiptService::class)->cancel($r, $owner, ['Paid twice', 'Wrong student', 'Wrong amount'][mt_rand(0, 2)]);
        }

        // Expenses each month: hall rent, printing, salary ... (never more than the month's income)
        for ($m = $start->startOfMonth(); $m->lte($today); $m = $m->addMonth()) {
            $items = [
                ['Hall rent', 'Hall rent '.$m->format('F'), 15000, 5],
                ['Printing & tutes', 'Tutes and papers', mt_rand(4000, 9000), 12],
                ['Staff salary', 'Assistant '.$m->format('F'), 12000, 28],
                ['Electricity & water', 'Bills', mt_rand(2500, 4500), 20],
                ['Advertising', 'Facebook boost', mt_rand(1500, 3000), 2],
            ];
            foreach ($items as [$category, $description, $amount, $day]) {
                $date = $m->setDay(min($day, $m->daysInMonth));
                if ($date->gt($today)) {
                    continue;
                }
                try {
                    Expense::checkWithinIncome($date->toDateString(), (float) $amount);
                } catch (\Illuminate\Validation\ValidationException) {
                    continue;
                }
                $this->at($date->setTime(17, 0));
                Expense::create(['date' => $date->toDateString(), 'category' => $category, 'description' => $description, 'amount' => $amount,
                    'payment_method' => $category === 'Hall rent' ? 'bank_transfer' : 'cash', 'added_by' => $owner->id]);
            }
        }
    }
}
