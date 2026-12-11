<div data-quick-edit-form>
<div class="card-moderne eqe-form-shell">
        <div class="p-lg">
            @if ($errors->any())
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @include('esbtp.etudiants.partials.edit-form', ['etudiant' => $etudiant, 'isEmbedded' => true])
        </div>
    </div>
</div>

@push('scripts')
    @include('esbtp.etudiants.partials.edit-form-scripts')
@endpush
