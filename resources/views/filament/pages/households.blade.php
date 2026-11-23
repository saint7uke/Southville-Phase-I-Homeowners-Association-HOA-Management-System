<x-filament-panels::page>
    <div class="hoa-rbi">
        <p class="hoa-rbi__intro">{{ __('Centralized RBI database for resident and household information.') }}</p>

        <div class="hoa-rbi__tabs" role="tablist" aria-label="{{ __('RBI workspace sections') }}">
            <button id="rbi-households-tab" type="button" role="tab" aria-selected="{{ $activeTab === 'households' ? 'true' : 'false' }}" aria-controls="rbi-households-panel"
                x-ref="householdsTab" x-on:focus="$wire.set('activeTab', 'households')" x-on:keydown.right.prevent="$refs.residentsTab.focus()"
                wire:click="$set('activeTab', 'households')" class="hoa-rbi__tab">
                {{ __('Form A — Households') }}
            </button>
            <button id="rbi-residents-tab" type="button" role="tab" aria-selected="{{ $activeTab === 'residents' ? 'true' : 'false' }}" aria-controls="rbi-residents-panel"
                x-ref="residentsTab" x-on:focus="$wire.set('activeTab', 'residents')" x-on:keydown.left.prevent="$refs.householdsTab.focus()" x-on:keydown.right.prevent="$refs.reportTab.focus()"
                wire:click="$set('activeTab', 'residents')" class="hoa-rbi__tab">
                {{ __('Form B — Individual residents') }}
            </button>
            <button id="rbi-report-tab" type="button" role="tab" aria-selected="{{ $activeTab === 'report' ? 'true' : 'false' }}" aria-controls="rbi-report-panel"
                x-ref="reportTab" x-on:focus="$wire.set('activeTab', 'report')" x-on:keydown.left.prevent="$refs.residentsTab.focus()"
                wire:click="$set('activeTab', 'report')" class="hoa-rbi__tab">
                {{ __('Form C — Monitoring report') }}
            </button>
        </div>

            @if ($activeTab === 'households')
            <section id="rbi-households-panel" role="tabpanel" tabindex="0" aria-labelledby="rbi-households-tab" class="hoa-rbi__panel">
                <header class="hoa-rbi__section-heading">
                    <div><h2>{{ __('RBI Form A — Household and household members') }}</h2><p>{{ __('Review household records and confirm the current member roster.') }}</p></div>
                </header>
                <div class="hoa-rbi__notice">
                    <strong>{{ __('RBI Form A') }}</strong>
                    <span>{{ __('Form A manages household records. Use a household’s member actions to review individual Form B details.') }}</span>
                </div>
                <p>{{ __('Export each household using its Form A PDF action. Exports reflect the current records and disclose review gaps.') }}</p>
                <div id="rbi-households" class="hoa-rbi__table">{{ $this->table }}</div>
            </section>
            @else
                <section id="rbi-households-panel" role="tabpanel" tabindex="0" aria-labelledby="rbi-households-tab" hidden class="hoa-rbi__panel"></section>
            @endif
            @if ($activeTab === 'residents')
            <section id="rbi-residents-panel" role="tabpanel" tabindex="0" aria-labelledby="rbi-residents-tab" class="hoa-rbi__panel">
                <header class="hoa-rbi__section-heading">
                    <div><h2>{{ __('RBI Form B — Individual resident information') }}</h2><p>{{ __('Search current household members and open each person’s existing RBI review workflow.') }}</p></div>
                </header>
                <div class="hoa-rbi__notice"><strong>{{ __('Resident data') }}</strong><span>{{ __('Age is calculated from the recorded birth date. Linked identity fields come from the verified resident profile; sensitive identifiers not required for this workflow are not displayed.') }}</span></div>
                <p>{{ __('Admins can export each resident using the Form B PDF action. Review details before using an export for submission.') }}</p>
                <div id="rbi-residents" class="hoa-rbi__table">{{ $this->table }}</div>
            </section>
            @else
                <section id="rbi-residents-panel" role="tabpanel" tabindex="0" aria-labelledby="rbi-residents-tab" hidden class="hoa-rbi__panel"></section>
            @endif
            <section id="rbi-report-panel" role="tabpanel" tabindex="0" aria-labelledby="rbi-report-tab" @if ($activeTab !== 'report') hidden @endif class="hoa-rbi__panel">
                <header class="hoa-rbi__section-heading">
                    <div>
                        <h2>{{ __('RBI Form C — Semestral Monitoring Report') }}</h2>
                        <p>{{ __('Preview computed population totals, review missing data, then save a dated snapshot for the selected semester.') }}</p>
                    </div>
                </header>

                <section class="hoa-rbi__report-controls" aria-label="{{ __('Reporting period and actions') }}">
                    <h3>{{ __('Reporting period') }}</h3>
                    <div class="hoa-rbi__toolbar">
                    <label>
                        <span>{{ __('Select semester') }}</span>
                        <select wire:model="rbiSemester">
                            <option value="1">{{ __('First semester') }}</option>
                            <option value="2">{{ __('Second semester') }}</option>
                        </select>
                    </label>
                    <label>
                        <span>{{ __('Calendar year') }}</span>
                        <input type="number" min="2000" max="{{ now()->year }}" wire:model="rbiYear">
                    </label>
                    <div class="hoa-rbi__report-action">
                        <span>{{ __('Report actions') }}</span>
                        <x-filament::button color="success" icon="heroicon-o-document-chart-bar" wire:click="previewRbiReport">{{ __('Preview report') }}</x-filament::button>
                    </div>
                    </div>
                </section>

                @if ($rbiPreview)
                    <div class="hoa-rbi__report-state" role="status">{{ __('Preview only — no snapshot has been saved yet.') }} {{ __('Review the data and completeness sections before saving.') }}</div>
                @endif

                @if ($rbiPreview)
                    <section class="hoa-rbi__report" aria-label="{{ __('Population summary') }}">
                        <h3 class="hoa-rbi__subheading">{{ __('Population summary') }}</h3>
                        <div class="hoa-rbi__summary">
                            <article class="hoa-rbi__metric">
                                <span>{{ __('Total population') }}</span>
                                <strong>{{ $rbiPreview['total_population'] }}</strong>
                            </article>
                            <article class="hoa-rbi__metric">
                                <span>{{ __('Total households') }}</span>
                                <strong>{{ $rbiPreview['total_households'] }}</strong>
                            </article>
                            <article class="hoa-rbi__metric {{ ($rbiPreview['total_families'] ?? null) === null ? 'hoa-rbi__metric--review' : '' }}">
                                <span>{{ __('Total families') }}</span>
                                <strong>{{ $rbiPreview['total_families'] ?? __('Review required') }}</strong>
                            </article>
                        </div>

                        <section class="hoa-rbi__age-section">
                            <h3 class="hoa-rbi__subheading">{{ __('Age and sex distribution') }}</h3>
                            <div class="hoa-rbi__table-scroll">
                                <table class="hoa-rbi__data-table hoa-rbi__data-table--numeric">
                                    <thead><tr><th>{{ __('Age bracket') }}</th><th>{{ __('Male') }}</th><th>{{ __('Female') }}</th><th>{{ __('Total') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($rbiPreview['age_brackets'] as $bracket => $counts)
                                            <tr>
                                                <th scope="row">{{ $bracket === 'unknown' ? __('Unknown age') : $bracket }}</th>
                                                <td>{{ $counts['male'] }}</td><td>{{ $counts['female'] }}</td><td>{{ $counts['total'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <details class="hoa-rbi__details">
                            <summary>{{ __('Classification totals') }}</summary>
                            <div class="hoa-rbi__classification-grid">
                                <section>
                                    <h4>{{ __('Sector totals') }}</h4>
                                    <dl class="hoa-rbi__totals">
                                        @foreach ($rbiPreview['sectors'] as $key => $count)
                                            <div><dt>{{ __($rbiPreview['sector_labels'][$key]) }}</dt><dd>{{ $count }}</dd></div>
                                        @endforeach
                                    </dl>
                                </section>
                                <section>
                                    <h4>{{ __('Civil status totals') }}</h4>
                                    <dl class="hoa-rbi__totals">
                                        @foreach ($rbiPreview['civil_status'] as $key => $count)
                                            <div><dt>{{ __(ucfirst($key)) }}</dt><dd>{{ $count }}</dd></div>
                                        @endforeach
                                    </dl>
                                </section>
                                <section>
                                    <h4>{{ __('Citizenship totals') }}</h4>
                                    <dl class="hoa-rbi__totals">
                                        @foreach ($rbiPreview['citizenship'] as $key => $count)
                                            <div><dt>{{ __(ucfirst($key)) }}</dt><dd>{{ $count }}</dd></div>
                                        @endforeach
                                    </dl>
                                </section>
                            </div>
                        </details>

                        <details class="hoa-rbi__details">
                            <summary>{{ __('Occupation totals (supplemental)') }}</summary>
                            <dl class="hoa-rbi__totals hoa-rbi__totals--occupations">
                                @forelse ($rbiPreview['occupations'] as $occupation => $count)
                                    <div><dt>{{ __($rbiPreview['occupation_labels'][$occupation] ?? $occupation) }}</dt><dd>{{ $count }}</dd></div>
                                @empty
                                    <p>{{ __('No occupation details recorded.') }}</p>
                                @endforelse
                            </dl>
                        </details>

                        <details class="hoa-rbi__details">
                            <summary>{{ __('Data completeness and review gaps') }}</summary>
                            <dl class="hoa-rbi__totals hoa-rbi__totals--gaps">
                                @foreach ($rbiPreview['missing'] as $field => $count)
                                    <div><dt>{{ __(str_replace('_', ' ', ucfirst($field))) }}</dt><dd>{{ $count }}</dd></div>
                                @endforeach
                            </dl>
                            <h4>{{ __('Review outcomes by Form B field') }}</h4>
                            <div class="hoa-rbi__table-scroll">
                                <table class="hoa-rbi__data-table">
                                    <thead><tr><th>{{ __('Field') }}</th><th>{{ __('Resident confirmed') }}</th><th>{{ __('Unknown') }}</th><th>{{ __('Declined') }}</th><th>{{ __('Not applicable') }}</th><th>{{ __('Not reviewed') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($rbiPreview['review_outcomes'] as $field => $outcomes)
                                            <tr><th scope="row">{{ __(str_replace('_', ' ', $field)) }}</th><td>{{ $outcomes['confirmed'] }}</td><td>{{ $outcomes['unknown'] }}</td><td>{{ $outcomes['declined'] }}</td><td>{{ $outcomes['not_applicable'] }}</td><td>{{ $outcomes['not_reviewed'] }}</td></tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <h4>{{ __('Form B review outcomes') }}</h4>
                            <dl class="hoa-rbi__totals hoa-rbi__totals--gaps">
                                @foreach ($rbiPreview['review_dispositions'] as $disposition => $count)
                                    <div><dt>{{ __(ucfirst(str_replace('_', ' ', $disposition))) }}</dt><dd>{{ $count }}</dd></div>
                                @endforeach
                                @foreach ($rbiPreview['unreviewed_fields'] as $field => $count)
                                    @if ($count > 0)
                                        <div><dt>{{ __('Not reviewed: :field', ['field' => __(str_replace('_', ' ', $field))]) }}</dt><dd>{{ $count }}</dd></div>
                                    @endif
                                @endforeach
                            </dl>
                        </details>

                        <p class="hoa-rbi__snapshot-note">
                            {{ __('Snapshot date') }}: {{ \Illuminate\Support\Carbon::parse($rbiPreview['snapshot_at'])->format('M j, Y g:i A') }}.
                            {{ __('Totals reflect current non-archived, non-ended household members as of this date; unknown classifications are disclosed, not inferred.') }}
                        </p>
                        <div class="hoa-rbi__save-row">
                            <x-filament::button wire:click="saveRbiReport" :disabled="! $rbiPreview['can_snapshot']">{{ __('Save reviewed snapshot') }}</x-filament::button>
                            @if (! $rbiPreview['can_snapshot'])
                                <span>{{ __('Review every current household roster, family count, and applicable Form B field before saving this report.') }}</span>
                            @endif
                        </div>
                    </section>
                @endif

                <section class="hoa-rbi__saved">
                    <h3 class="hoa-rbi__subheading">{{ __('Saved Form C snapshots') }}</h3>
                    <div class="hoa-rbi__table-scroll">
                        <table class="hoa-rbi__data-table">
                            <thead><tr><th>{{ __('Period') }}</th><th>{{ __('Snapshot date') }}</th><th>{{ __('Saved by') }}</th><th>{{ __('Population') }}</th><th>{{ __('Actions') }}</th></tr></thead>
                            <tbody>
                                @forelse ($this->rbiSnapshots() as $snapshot)
                                    <tr>
                                        <td>{{ __('Semester :semester, :year', ['semester' => $snapshot->semester, 'year' => $snapshot->year]) }}</td>
                                        <td>{{ $snapshot->snapshot_at->format('M j, Y g:i A') }}</td>
                                        <td>{{ $snapshot->creator?->full_name }}</td>
                                        <td>{{ $snapshot->report_data['total_population'] ?? 0 }}</td>
                                        <td>
                                            @if (auth()->user()?->hasRole('hoa_admin'))
                                                <a href="{{ route('admin.rbi.form-c.pdf', $snapshot) }}">{{ __('Download PDF') }}</a>
                                            @else
                                                <span>{{ __('Admin export only') }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="hoa-rbi__empty">{{ __('No saved snapshots yet.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </section>
    </div>
</x-filament-panels::page>
