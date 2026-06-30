@extends('layouts.store')
@section('title', 'lotwise — find your car')

@section('content')
    {{-- Conversational AI advisor: the product's headline feature --}}
    <section x-data="advisor()" class="space-y-5">
        <div class="rounded-2xl p-8 text-white"
             style="background-image: linear-gradient(to bottom right, #2563eb, #1e40af);">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold">Describe the car you want.</h1>
                    <p class="mt-1 text-indigo-100">Not dropdowns — just say what matters. I'll ask if I need more.</p>
                </div>
                <button x-show="transcript.length" x-on:click="reset()"
                        class="text-xs text-indigo-100 hover:text-white underline shrink-0">Start over</button>
            </div>

            {{-- Conversation transcript --}}
            <div x-show="transcript.length" class="mt-5 space-y-2">
                <template x-for="(t, i) in transcript" :key="i">
                    <div :class="t.role === 'user' ? 'text-right' : ''">
                        <span class="inline-block rounded-2xl px-4 py-2 text-sm max-w-[80%]"
                              :class="t.role === 'user' ? 'bg-white/90 text-slate-800' : 'bg-indigo-800/60 text-indigo-50'"
                              x-text="t.text"></span>
                    </div>
                </template>
            </div>

            {{-- Animated working status --}}
            <div x-show="loading" x-cloak class="mt-4 flex items-center gap-3 text-indigo-100">
                <svg class="animate-spin h-5 w-5" viewBox="0 0 24 24" fill="none">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span class="text-sm" x-text="statusText"></span>
            </div>

            {{-- Clarifying questions: pick across several at once, then Continue --}}
            <div x-show="!loading && questions.length" x-cloak class="mt-5 space-y-4">
                <template x-for="(q, qi) in questions" :key="qi">
                    <div>
                        <p class="text-indigo-50 text-sm font-medium" x-text="q.prompt"></p>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <template x-for="opt in q.options" :key="opt">
                                <button type="button" x-text="opt"
                                        x-on:click="q.key === 'relax' ? pickRelax(opt) : toggle(qi, opt)"
                                        class="rounded-full px-3 py-1.5 text-sm border transition"
                                        :class="(q.key !== 'relax' && isSel(qi, opt))
                                            ? 'bg-white text-indigo-700 border-white font-medium'
                                            : 'bg-white/15 hover:bg-white/30 border-white/30 text-white'"></button>
                            </template>
                        </div>
                        <button type="button" x-on:click="askHelp(qi)" :disabled="helpLoading"
                                class="mt-1.5 text-indigo-200 hover:text-white text-xs underline disabled:opacity-50">
                            <span x-show="helpAsked !== qi">Not sure? Which is best &amp; why?</span>
                            <span x-show="helpAsked === qi && helpLoading">Thinking…</span>
                            <span x-show="helpAsked === qi && !helpLoading">Ask again</span>
                        </button>
                    </div>
                </template>

                <div class="flex flex-col sm:flex-row gap-3 pt-1">
                    <input x-model="input" x-on:keydown.enter.prevent="submitBatch()"
                           placeholder="Add anything else (optional)…"
                           class="flex-1 rounded-xl bg-white px-4 py-3 text-slate-800 placeholder-slate-400 shadow-sm focus:outline-none focus:ring-2 focus:ring-white/70">
                    <button type="button" x-on:click="submitBatch()" :disabled="!hasPicks()"
                            class="rounded-xl bg-white text-indigo-700 font-semibold px-6 py-3 hover:bg-indigo-50 disabled:opacity-50">
                        Continue &rarr;
                    </button>
                </div>
            </div>

            {{-- Initial / free-form input (hidden while answering questions) --}}
            <div x-show="!loading && !questions.length" class="mt-5">
                <form x-on:submit.prevent="submitFree()" class="flex flex-col sm:flex-row gap-3">
                    <input x-model="input"
                           placeholder="$8,000 total, reliable family crossover, low damage, near Texas"
                           class="flex-1 rounded-xl bg-white px-4 py-3 text-slate-800 placeholder-slate-400 shadow-sm focus:outline-none focus:ring-2 focus:ring-white/70">
                    <button type="submit" :disabled="!input.trim()"
                            class="rounded-xl bg-white text-blue-700 font-semibold px-6 py-3 hover:bg-blue-50 disabled:opacity-60">
                        <span x-text="transcript.length ? 'Send' : 'Search with AI'"></span>
                    </button>
                    <button type="button" x-on:click="ask(input)" :disabled="!input.trim()" title="Ask the advisor"
                            class="rounded-xl bg-blue-500/40 hover:bg-blue-500/60 border border-white/30 text-white font-semibold px-5 py-3 disabled:opacity-50">
                        Ask 🤔
                    </button>
                </form>
                <p class="mt-2 text-indigo-100 text-xs">
                    Tip: ask me things like <button type="button" class="underline hover:text-white"
                        x-on:click="ask('Which of these is the best buy and why?')">“which of these is best?”</button>
                    or “is salvage title worth it?”
                </p>
            </div>
        </div>

        {{-- Ranked AI results --}}
        <div x-show="results.length" x-cloak>
            <h2 class="mb-4 font-semibold text-slate-700"><span x-text="results.length"></span> ranked matches</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5">
                <template x-for="r in results" :key="r.lot_id">
                    <a :href="'{{ url('/lots') }}/' + r.lot_id"
                       class="block bg-white rounded-xl border border-slate-200 overflow-hidden hover:shadow-md hover:border-indigo-300 transition">
                        <div class="aspect-[4/3] bg-slate-100">
                            <img :src="r.lot.photo_urls && r.lot.photo_urls[0]" :alt="r.lot.title"
                                 class="w-full h-full object-cover" loading="lazy">
                        </div>
                        <div class="p-4">
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="font-semibold leading-tight" x-text="r.lot.title"></h3>
                                <span class="text-indigo-600 font-bold whitespace-nowrap"
                                      x-text="money(r.lot.estimated_total)"></span>
                            </div>
                            <p class="mt-1 text-xs text-slate-500" x-text="meta(r.lot)"></p>
                            <p class="mt-2 text-sm text-slate-700 bg-indigo-50 rounded-lg p-2">
                                <span class="font-medium text-indigo-700">Why this fits:</span>
                                <span x-text="r.reason"></span>
                            </p>
                        </div>
                    </a>
                </template>
            </div>
        </div>
    </section>

    <script>
        function advisor() {
            return {
                conversation: [], transcript: [], input: '',
                loading: false, status: '', questions: [], results: [],
                selections: [],
                helpLoading: false, helpAsked: null,
                statusText: '', _timer: null,
                phrases: [
                    'Understanding your request…',
                    'Checking available cars…',
                    'Comparing models & trims…',
                    'Matching your budget…',
                    'Estimating fees & repairs…',
                    'Ranking the best fits…',
                ],
                money(n) { return '$' + Math.round(n || 0).toLocaleString(); },
                meta(l) {
                    const bits = [];
                    if (l.odometer) bits.push(l.odometer.toLocaleString() + ' mi');
                    if (l.damage_severity) bits.push(l.damage_severity + ' damage');
                    if (l.title_status) bits.push(l.title_status);
                    if (l.location_state) bits.push(l.location_city + ', ' + l.location_state);
                    return bits.join(' · ');
                },
                // --- multi-select across questions ---
                isSel(qi, opt) { return (this.selections[qi] || []).includes(opt); },
                toggle(qi, opt) {
                    const arr = this.selections[qi] || (this.selections[qi] = []);
                    const i = arr.indexOf(opt);
                    if (i >= 0) arr.splice(i, 1); else arr.push(opt);
                    this.selections = this.selections.slice(); // nudge reactivity
                },
                hasPicks() {
                    return this.input.trim().length > 0 ||
                        this.selections.some(a => a && a.length);
                },
                // --- animated status ---
                startStatus() {
                    let i = 0; this.statusText = this.phrases[0];
                    this._timer = setInterval(() => {
                        i = (i + 1) % this.phrases.length;
                        this.statusText = this.phrases[i];
                    }, 1300);
                },
                stopStatus() { clearInterval(this._timer); this.statusText = ''; },

                reset() {
                    this.conversation = []; this.transcript = []; this.input = '';
                    this.questions = []; this.results = []; this.status = ''; this.selections = [];
                },
                // Is the typed text a question (advice) rather than search criteria?
                looksLikeQuestion(t) {
                    t = (t || '').trim();
                    return /\?\s*$/.test(t) ||
                        /^(which|what|why|how|should|is|are|can|could|would|do you|recommend|help)\b/i.test(t);
                },
                // Free-form submit: route questions to the advisor, else search.
                submitFree() {
                    if (this.looksLikeQuestion(this.input)) this.ask(this.input);
                    else this.send(this.input);
                },
                // Compact current results to give the advisor context.
                _compactResults() {
                    return this.results.map(r => ({
                        title: r.lot.title, estimated_total: r.lot.estimated_total,
                        damage_severity: r.lot.damage_severity, title_status: r.lot.title_status,
                        odometer: r.lot.odometer, location_city: r.lot.location_city,
                        location_state: r.lot.location_state,
                    }));
                },
                // Ask the advisor a free question (about a clarifying Q or the results).
                async ask(text, opts = {}) {
                    text = (text || '').trim();
                    if (!text || this.helpLoading) return;
                    this.helpLoading = true;
                    this.transcript.push({ role: 'user', text: '🤔 ' + text });
                    this.input = ''; this.questions = [];
                    try {
                        const res = await fetch('{{ route('storefront.advise') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify({
                                conversation: this.conversation,
                                question: text,
                                topic: opts.topic || null,
                                lots: this._compactResults(),
                            }),
                        });
                        const d = await res.json();
                        this.transcript.push({ role: 'assistant', text: d.advice || 'Pick whichever suits you best.' });
                        // Offer the advisor's suggestions as tap-to-search chips.
                        if (d.suggestions && d.suggestions.length) {
                            this.questions = [{ key: 'relax', prompt: 'Want me to search one of these?', options: d.suggestions }];
                        }
                    } catch (e) {
                        this.transcript.push({ role: 'assistant', text: 'Could not load advice right now.' });
                    } finally {
                        this.helpLoading = false;
                    }
                },
                // "Which is best & why?" under a specific clarifying question.
                async askHelp(qi) {
                    const q = this.questions[qi];
                    this.helpAsked = qi;
                    await this.ask(q.prompt + ' — which is best?', { topic: q.key });
                },
                // A "relax" suggestion is a full restated query — search it fresh,
                // skipping the narrowing round (the user explicitly chose it).
                pickRelax(opt) {
                    const q = opt.replace(/\s*\(\d+ found\)\s*$/, '');
                    this.reset();
                    this.send(q, true);
                },
                // Collect picks from every question + free text into one turn.
                submitBatch() {
                    if (!this.hasPicks()) return;
                    const parts = [];
                    this.questions.forEach((q, qi) => {
                        const sel = this.selections[qi] || [];
                        if (sel.length) parts.push(q.prompt + ' ' + sel.join(' or '));
                    });
                    const extra = this.input.trim();
                    if (extra) parts.push(extra);
                    this.send(parts.join('; '));
                },
                async send(text, direct = false) {
                    text = (text || '').trim();
                    if (!text || this.loading) return;
                    this.conversation.push(text);
                    this.transcript.push({ role: 'user', text });
                    this.input = ''; this.questions = []; this.selections = [];
                    this.results = []; this.loading = true; this.startStatus();
                    try {
                        const res = await fetch('{{ route('storefront.advisor') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            },
                            body: JSON.stringify({ conversation: this.conversation, direct }),
                        });
                        const d = await res.json();
                        this.status = d.status || '';
                        this.questions = d.questions || [];
                        this.selections = this.questions.map(() => []);
                        this.results = d.results || [];
                        if (d.user_message) this.transcript.push({ role: 'assistant', text: d.user_message });
                        else if (this.results.length) this.transcript.push({ role: 'assistant', text: 'Here are ' + this.results.length + ' ranked matches.' });
                    } catch (e) {
                        this.transcript.push({ role: 'assistant', text: 'Search service is unavailable. Please try again.' });
                    } finally {
                        this.loading = false; this.stopStatus();
                    }
                },
            }
        }
    </script>
    <style>[x-cloak]{display:none!important}</style>

    <div class="mt-8 grid grid-cols-1 lg:grid-cols-4 gap-6">
        {{-- Classic filters --}}
        <aside class="lg:col-span-1">
            <form method="GET" class="bg-white rounded-xl border border-slate-200 p-4 space-y-4 text-sm">
                <h2 class="font-semibold text-slate-700">Filters</h2>

                <label class="block">
                    <span class="text-slate-500">Make</span>
                    <select name="make" class="mt-1 w-full rounded-lg border-slate-300 border px-2 py-1.5">
                        <option value="">Any</option>
                        @foreach($makes as $m)
                            <option value="{{ $m }}" @selected(($filters['make'] ?? '') === $m)>{{ $m }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block">
                    <span class="text-slate-500">Body type</span>
                    <select name="body_type" class="mt-1 w-full rounded-lg border-slate-300 border px-2 py-1.5">
                        <option value="">Any</option>
                        @foreach($bodyTypes as $b)
                            <option value="{{ $b }}" @selected(($filters['body_type'] ?? '') === $b)>{{ ucfirst($b) }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block">
                    <span class="text-slate-500">State</span>
                    <select name="state" class="mt-1 w-full rounded-lg border-slate-300 border px-2 py-1.5">
                        <option value="">Any</option>
                        @foreach($states as $s)
                            <option value="{{ $s }}" @selected(($filters['state'] ?? '') === $s)>{{ $s }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="block">
                    <span class="text-slate-500">Max total budget ($)</span>
                    <input type="number" name="max_total" value="{{ $filters['max_total'] ?? '' }}"
                           class="mt-1 w-full rounded-lg border-slate-300 border px-2 py-1.5" placeholder="8000">
                </label>

                <label class="block">
                    <span class="text-slate-500">Max damage</span>
                    <select name="max_damage" class="mt-1 w-full rounded-lg border-slate-300 border px-2 py-1.5">
                        <option value="">Any</option>
                        @foreach(['none','minor','moderate','severe'] as $d)
                            <option value="{{ $d }}" @selected(($filters['max_damage'] ?? '') === $d)>{{ ucfirst($d) }}</option>
                        @endforeach
                    </select>
                </label>

                <div class="flex gap-2">
                    <button class="flex-1 rounded-lg bg-indigo-600 text-white px-3 py-2 hover:bg-indigo-700">Apply</button>
                    <a href="{{ route('storefront.index') }}" class="rounded-lg border border-slate-300 px-3 py-2 text-slate-600">Reset</a>
                </div>
            </form>
        </aside>

        {{-- Results grid --}}
        <section class="lg:col-span-3">
            <div class="flex items-center justify-between gap-4 mb-4">
                <p class="text-sm text-slate-500">{{ number_format($lots->total()) }} auction lots</p>
                {{-- Sort: GET form, preserves active filters, auto-submits on change --}}
                <form method="GET" class="flex items-center gap-2 text-sm">
                    @foreach($filters as $k => $v)
                        @if($v !== null && $v !== '')
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endif
                    @endforeach
                    <label for="sort" class="text-slate-500 whitespace-nowrap">Sort by</label>
                    <select id="sort" name="sort" onchange="this.form.submit()"
                            class="rounded-lg border border-slate-300 px-2 py-1.5 bg-white">
                        <option value="price_asc"      @selected($sort === 'price_asc')>Price: low to high</option>
                        <option value="price_desc"     @selected($sort === 'price_desc')>Price: high to low</option>
                        <option value="sale_date"      @selected($sort === 'sale_date')>Auction date: soonest</option>
                        <option value="sale_date_desc" @selected($sort === 'sale_date_desc')>Auction date: latest</option>
                        <option value="year_desc"      @selected($sort === 'year_desc')>Year: newest</option>
                        <option value="miles_asc"      @selected($sort === 'miles_asc')>Mileage: lowest</option>
                    </select>
                </form>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-5">
                @foreach($lots as $lot)
                    @include('partials.lot-card', ['lot' => $lot])
                @endforeach
            </div>
            <div class="mt-6">{{ $lots->links() }}</div>
        </section>
    </div>
@endsection
