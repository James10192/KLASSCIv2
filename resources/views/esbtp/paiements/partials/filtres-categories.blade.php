<form id="suivi-filter-form" method="GET">
    @if($anneeId)
        <input type="hidden" name="annee_id" value="{{ $anneeId }}">
    @endif
    <div class="sc-filters-row">
        <div class="sc-field">
            <label for="filiere_id">Filière</label>
            <select name="filiere_id" id="filiere_id" class="form-select">
                <option value="">Toutes les filières</option>
                @foreach($filieres as $filiere)
                    <option value="{{ $filiere->id }}" {{ $filiereId == $filiere->id ? 'selected' : '' }}>
                        {{ $filiere->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="sc-field">
            <label for="niveau_id">Niveau d'étude</label>
            <select name="niveau_id" id="niveau_id" class="form-select">
                <option value="">Tous les niveaux</option>
                @foreach($niveaux as $niveau)
                    <option value="{{ $niveau->id }}" {{ $niveauId == $niveau->id ? 'selected' : '' }}>
                        {{ $niveau->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="sc-field">
            <label for="category_id">Catégorie détaillée</label>
            <select name="category_id" id="category_id" class="form-select">
                <option value="">Vue d'ensemble</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" {{ $categoryId == $category->id ? 'selected' : '' }}>
                        {{ $category->name }}
                    </option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="sc-filter-submit">
            <i class="fas fa-filter"></i>Filtrer
        </button>
    </div>
</form>
