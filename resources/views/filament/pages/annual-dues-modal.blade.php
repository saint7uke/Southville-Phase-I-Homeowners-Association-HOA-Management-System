<div>
    <p class="mb-4">{{ __('Monthly dues breakdown for :year', ['year' => $year]) }}</p>
    <div class="hoa-annual-scroll" tabindex="0" role="region" aria-label="{{ __('Annual dues summary') }}">
        <table class="hoa-annual-table">
            <thead>
                <tr>
                    <th>{{ __('Month') }}</th>
                    <th>{{ __('Charges') }}</th>
                    <th>{{ __('Verified payments') }}</th>
                    <th>{{ __('Pending payments') }}</th>
                    <th>{{ __('Penalties') }}</th>
                    <th>{{ __('Balance') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($summary['months'] as $month)
                    <tr>
                        <th>{{ __(date('F', mktime(0, 0, 0, $month['month'], 1))) }}</th>
                        @if (! $month['assessed'])
                            <td colspan="5">{{ __('Not assessed') }}</td>
                        @else
                            @foreach (['charges', 'paid', 'pending', 'penalties', 'balance'] as $key)
                                <td>PHP {{ $month[$key] }}</td>
                            @endforeach
                        @endif
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <th>{{ __('Yearly totals') }}</th>
                    @foreach ($summary['totals'] as $amount)
                        <td>PHP {{ $amount }}</td>
                    @endforeach
                </tr>
            </tfoot>
        </table>
    </div>
</div>
