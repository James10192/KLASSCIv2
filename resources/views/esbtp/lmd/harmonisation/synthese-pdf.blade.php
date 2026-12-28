<x-pdf-document title="Synthèse des départements" :subtitle="$periode" orientation="landscape">
    <table class="report-table">
        @foreach($rows as $row)
            <tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
        @endforeach
    </table>
</x-pdf-document>
