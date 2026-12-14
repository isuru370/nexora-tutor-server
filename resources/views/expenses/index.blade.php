@php
    $rs = fn ($v) => 'Rs. '.number_format((float) $v, 2);
    $input = 'mt-1 block w-full rounded-xl border-0 bg-surface px-3.5 py-2.5 ring-1 ring-navy-100 focus:bg-white focus:ring-2 focus:ring-brand-500';
    $label = 'block text-sm font-medium text-navy-700';
    $today = now(\App\Services\Reports\Reports::tz())->toDateString();
    $form = session('_form');
    $reopen = $form ? [
        'id' => str_starts_with($form, 'edit-') ? (int) substr($form, 5) : null,
        'date' => old('date', $today), 'category' => old('category', ''), 'description' => old('description', ''),
        'amount' => old('amount', ''), 'payment_method' => old('payment_method', 'cash'),
    ] : null;
    $max = max(1, $byCategory->max() ?? 1);
@endphp

<x-layouts.app title="Expenses · Nexora Tutor">
    <div x-data="{ edit: @js($reopen), blank: { id: null, date: @js($today), category: '', description: '', amount: '', payment_method: 'cash' } }"
         @keydown.escape.window="edit = null">

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold tracking-tight">Expenses</h1>
                <p class="mt-1 text-navy-500">{{ \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') }} · taken off the income in Reports</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @include('exports._buttons', ['route' => 'expenses.index', 'query' => array_filter(['month' => $month, 'category' => $category ?: null])])
                <button type="button" @click="edit = { ...blank }" class="btn-primary">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                    Add expense
                </button>
            </div>
        </div>

        <form method="GET" class="panel mt-6 flex flex-wrap items-center gap-3 p-3">
            <select name="month" onchange="this.form.submit()" class="rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-semibold ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                @foreach ($months as $value => $text)
                    <option value="{{ $value }}" @selected($month === $value)>{{ $text }}</option>
                @endforeach
            </select>
            <select name="category" onchange="this.form.submit()" class="rounded-xl border-0 bg-surface py-2.5 pr-9 pl-3 text-sm font-medium ring-1 ring-navy-100 focus:ring-2 focus:ring-brand-500">
                <option value="">All categories</option>
                @foreach ($categories as $c)
                    <option value="{{ $c }}" @selected($category === $c)>{{ $c }}</option>
                @endforeach
            </select>
        </form>

        <div class="mt-4 grid gap-4 lg:grid-cols-3">
            <div class="space-y-4">
                <div class="rounded-3xl bg-gradient-to-br from-red-600 to-red-800 p-5 text-white shadow-lg shadow-red-900/20">
                    <div class="text-xs font-medium text-white/70">Spent this month</div>
                    <div class="mt-1 text-3xl font-bold tracking-tight">{{ $rs($total) }}</div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-white/20"><div class="h-full rounded-full bg-white" style="width: {{ $income > 0 ? min(100, round($total / $income * 100)) : 0 }}%"></div></div>
                    <div class="mt-2 text-xs text-white/80">Income {{ $rs($income) }} · can still add <b>{{ $rs(max(0, $income - $total)) }}</b></div>
                    <a href="{{ route('reports.show', ['tab' => 'income', 'month' => $month]) }}" class="mt-2 inline-block text-xs font-semibold text-white/80 underline">See profit in Reports &rarr;</a>
                </div>
                <div class="panel p-5">
                    <h2 class="font-semibold">By category</h2>
                    <ul class="mt-3 space-y-3">
                        @forelse ($byCategory as $name => $sum)
                            <li>
                                <div class="flex justify-between gap-2 text-sm"><span class="truncate">{{ $name }}</span><span class="font-semibold">{{ $rs($sum) }}</span></div>
                                <div class="mt-1 h-1.5 rounded-full bg-navy-50"><div class="h-full rounded-full bg-red-500" style="width: {{ round($sum / $max * 100) }}%"></div></div>
                            </li>
                        @empty
                            <li class="text-sm text-navy-500">Nothing spent this month.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            <div class="lg:col-span-2">
                @if ($expenses->isEmpty())
                    <div class="panel p-10 text-center">
                        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-red-50 text-2xl">🧾</div>
                        <p class="mt-4 font-semibold">No expenses {{ $category ? 'in '.$category : 'this month' }}</p>
                        <button type="button" @click="edit = { ...blank }" class="btn-primary mt-4">Add expense</button>
                    </div>
                @else
                    <ul class="panel divide-y divide-navy-50">
                        @foreach ($expenses as $e)
                            <li class="flex items-center gap-4 px-5 py-3">
                                <div class="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-xl bg-surface leading-none">
                                    <span class="text-[10px] font-semibold uppercase text-navy-500">{{ $e->date->format('M') }}</span>
                                    <span class="text-base font-bold">{{ $e->date->format('j') }}</span>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold">{{ $e->category }}</p>
                                    <p class="truncate text-sm text-navy-500">{{ $e->description ?: '—' }} · {{ $methods[$e->payment_method] ?? $e->payment_method }}</p>
                                </div>
                                <span class="font-bold whitespace-nowrap text-red-700">{{ $rs($e->amount) }}</span>
                                <button type="button" class="rounded-lg px-2 py-1 text-xs font-semibold text-brand-700 hover:bg-brand-50"
                                        @click="edit = @js(['id' => $e->id, 'date' => $e->date->toDateString(), 'category' => $e->category, 'description' => $e->description ?? '', 'amount' => (string) (float) $e->amount, 'payment_method' => $e->payment_method])">Edit</button>
                                <form method="POST" action="{{ route('expenses.destroy', $e->id) }}" onsubmit="return confirm('Remove this expense?')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="rounded-lg px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50">Remove</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-4">{{ $expenses->links() }}</div>
                @endif
            </div>
        </div>

        {{-- Add / edit --}}
        <template x-if="edit">
            <div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-950/50 p-4 backdrop-blur-sm sm:items-center" @click.self="edit = null">
                <form method="POST" :action="edit.id ? '{{ url('expenses') }}/' + edit.id : '{{ route('expenses.store') }}'" class="panel w-full max-w-md p-6">
                    @csrf
                    <template x-if="edit.id"><input type="hidden" name="_method" value="PUT"></template>
                    <input type="hidden" name="_form" :value="edit.id ? 'edit-' + edit.id : 'add'">
                    <h2 class="text-lg font-semibold" x-text="edit.id ? 'Change expense' : 'Add expense'"></h2>

                    @if ($errors->any())
                        <p class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-sm font-medium text-red-700">{{ $errors->first() }}</p>
                    @endif

                    <div class="mt-5 space-y-4">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="{{ $label }}">Date</label>
                                <input type="date" name="date" x-model="edit.date" max="{{ $today }}" required class="{{ $input }}">
                            </div>
                            <div>
                                <label class="{{ $label }}">Amount (Rs.)</label>
                                <input type="number" name="amount" x-model="edit.amount" step="0.01" min="0.01" required class="{{ $input }}">
                            </div>
                        </div>
                        <div>
                            <label class="{{ $label }}">Category</label>
                            <input name="category" x-model="edit.category" list="expense-categories" maxlength="60" required placeholder="Hall rent" class="{{ $input }}">
                            <datalist id="expense-categories">
                                @foreach ($categories as $c) <option value="{{ $c }}"> @endforeach
                            </datalist>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach (array_slice($categories, 0, 8) as $c)
                                    <button type="button" @click="edit.category = @js($c)" class="rounded-full px-2.5 py-1 text-xs font-medium ring-1 transition"
                                            :class="edit.category === @js($c) ? 'bg-brand-50 text-brand-700 ring-brand-500' : 'bg-white text-navy-700 ring-navy-100 hover:ring-brand-300'">{{ $c }}</button>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <label class="{{ $label }}">Description <span class="font-normal text-navy-500">(optional)</span></label>
                            <input name="description" x-model="edit.description" maxlength="255" placeholder="December hall rent" class="{{ $input }}">
                        </div>
                        <div>
                            <label class="{{ $label }}">Paid by</label>
                            <select name="payment_method" x-model="edit.payment_method" class="{{ $input }}">
                                @foreach ($methods as $k => $m) <option value="{{ $k }}">{{ $m }}</option> @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" @click="edit = null" class="btn-light">Close</button>
                        <button class="btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</x-layouts.app>
