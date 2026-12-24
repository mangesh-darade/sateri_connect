<?= $this->extend('layouts/main') ?>

<?php
$canManage  = function_exists('can') && can('ads.audiences');
$categories = ['' => 'None', 'housing' => 'Housing', 'employment' => 'Employment', 'credit' => 'Credit / financial products', 'social_issues' => 'Social issues, elections or politics'];
$typeLabels = ['saved' => 'Saved audience', 'advantage' => 'Advantage+ audience'];
$kindLabels = ['country' => 'Country', 'region' => 'State / region', 'city' => 'City', 'zip' => 'PIN code', 'geo_market' => 'Market area', 'pin' => 'Map pin'];
?>

<?= $this->section('header_actions') ?>
<?php if ($showArchived): ?>
    <a href="<?= site_url('ads/audiences') ?>" class="btn btn-outline-secondary btn-sm me-1">Active audiences</a>
<?php else: ?>
    <a href="<?= site_url('ads/audiences?archived=1') ?>" class="btn btn-outline-secondary btn-sm me-1">Show archived</a>
<?php endif; ?>
<?php if ($canManage): ?>
    <button type="button" class="btn btn-wa btn-sm" id="audNew"><i class="fas fa-plus me-1"></i> New audience</button>
<?php endif; ?>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="page-list" id="adsAudiencePage" data-can-manage="<?= $canManage ? '1' : '0' ?>" data-token="<?= $tokenSaved ? '1' : '0' ?>">

<?php if (! $tokenSaved): ?>
    <div class="alert alert-warning small">Location, interest and language search uses Meta's targeting search and needs the Meta access token saved in <a href="<?= site_url('ads/settings') ?>">Ad settings</a>. Until then audiences cannot be built.</div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-header"><h2 class="card-title mb-0"><?= $showArchived ? 'All audiences' : 'Saved audiences' ?></h2></div>
    <div class="card-body py-3">
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Name</th><th>Type</th><th>Locations</th><th>Age / gender</th><th>Detailed targeting</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                <?php if (empty($audiences)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No saved audiences yet.<?php if ($canManage): ?> Click <strong>New audience</strong> to build one from Meta locations and interests.<?php endif; ?></td></tr>
                <?php endif; ?>
                <?php foreach ($audiences as $a): ?>
                    <?php
                    $spec   = $a['spec'];
                    $places = [];
                    foreach ((array) ($spec['include'] ?? []) as $loc) {
                        $places[] = $loc['name'] . ((int) ($loc['radius'] ?? 0) > 0 ? ' +' . (int) $loc['radius'] . ' km' : '');
                    }
                    $excluded = count((array) ($spec['exclude'] ?? []));
                    $detail   = count((array) ($spec['interests'] ?? [])) + count((array) ($spec['behaviors'] ?? []))
                        + count((array) ($spec['work_positions'] ?? [])) + count((array) ($spec['work_employers'] ?? [])) + count((array) ($spec['industries'] ?? []));
                    ?>
                    <tr>
                        <td class="fw-medium">
                            <?= esc($a['name']) ?>
                            <?php if (! empty($a['special_category'])): ?><div class="small text-warning-emphasis"><?= esc($categories[$a['special_category']] ?? $a['special_category']) ?></div><?php endif; ?>
                        </td>
                        <td><?= esc($typeLabels[$a['audience_type']] ?? $a['audience_type']) ?></td>
                        <td class="small"><?= esc(implode(', ', array_slice($places, 0, 4))) ?><?= count($places) > 4 ? ' +' . (count($places) - 4) . ' more' : '' ?><?= $excluded > 0 ? '<div class="text-muted">' . $excluded . ' excluded</div>' : '' ?></td>
                        <td class="small"><?= (int) ($spec['age_min'] ?? 18) ?>-<?= (int) ($spec['age_max'] ?? 65) === 65 ? '65+' : (int) $spec['age_max'] ?>, <?= esc(['all' => 'All', 'male' => 'Men', 'female' => 'Women'][$spec['gender'] ?? 'all'] ?? 'All') ?></td>
                        <td class="small"><?= $detail > 0 ? $detail . ' selected' : '-' ?></td>
                        <td><span class="badge bg-<?= $a['status'] === 'active' ? 'success' : 'secondary' ?>"><?= esc(ucfirst($a['status'])) ?></span></td>
                        <td class="text-end text-nowrap">
                            <?php if ($canManage): ?>
                                <?php if ($a['status'] === 'active'): ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-aud-edit" data-id="<?= (int) $a['id'] ?>">Edit</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-aud-copy" data-id="<?= (int) $a['id'] ?>">Duplicate</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger js-aud-archive" data-id="<?= (int) $a['id'] ?>" data-name="<?= esc($a['name'], 'attr') ?>">Archive</button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-sm btn-outline-secondary js-aud-restore" data-id="<?= (int) $a['id'] ?>">Restore</button>
                                <?php endif; ?>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary js-aud-edit" data-id="<?= (int) $a['id'] ?>">View</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card d-none" id="audEditor">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="card-title mb-0" id="audEditorTitle">New audience</h2>
        <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" id="audClose">Close</button>
    </div>
    <div class="card-body py-3">
        <input type="hidden" id="audId" value="0">
        <div class="row g-3">
            <div class="col-md-5"><label class="form-label">Audience name *</label><input type="text" class="form-control" id="audName" maxlength="150" placeholder="e.g. Hadapsar home buyers"></div>
            <div class="col-md-3"><label class="form-label">Audience type</label>
                <select class="form-select" id="audType"><?php foreach ($typeLabels as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach; ?></select>
                <div class="form-text" id="audTypeHelp"></div>
            </div>
            <div class="col-md-4"><label class="form-label">Special ad category</label>
                <select class="form-select" id="audCategory"><?php foreach ($categories as $k => $v): ?><option value="<?= $k ?>"><?= esc($v) ?></option><?php endforeach; ?></select>
            </div>
        </div>
        <div class="alert alert-warning small mt-3 mb-0 d-none" id="audRestrict">Housing, employment and credit ads: age is fixed at 18 to 65, all genders, no PIN codes, a city radius of at least 25 km and no interest exclusions. Meta checks these rules again when the ad is created.</div>

        <hr>
        <h3 class="h6">Locations</h3>
        <p class="small text-muted">Search Meta locations: country, state, city, PIN code or market area. Only results Meta returns can be added. For an exact area (a shop, society or locality), use <strong>Pin an exact area</strong> below.</p>
        <div class="row g-3">
            <div class="col-md-2">
                <label class="form-label" for="audCountry">Country code</label>
                <input type="text" class="form-control text-uppercase" id="audCountry" list="audCountryList" maxlength="2" value="IN" placeholder="IN" autocomplete="off">
                <datalist id="audCountryList">
                    <?php foreach ($countries as $country): ?>
                        <option value="<?= esc($country['iso2'] ?? '', 'attr') ?>"><?= esc($country['name'] ?? '') ?></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-md-5 position-relative">
                <label class="form-label">Include locations</label>
                <input type="search" class="form-control js-aud-search" data-type="location" data-target="include" placeholder="e.g. Pune, Maharashtra, 411028" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="include"></div>
            </div>
            <div class="col-md-5 position-relative">
                <label class="form-label">Exclude locations</label>
                <input type="search" class="form-control js-aud-search" data-type="location" data-target="exclude" placeholder="e.g. 412207" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="exclude"></div>
            </div>
        </div>

        <div class="border rounded p-3 mt-3" id="audPinBox">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h4 class="h6 mb-0">Pin an exact area</h4>
                <span class="small text-muted">Radius 1 to 80 km, up to 200 pins</span>
            </div>
            <p class="small text-muted mb-2">Pick one or more states, then districts, then tahsils (list of the Local Government Directory of India). Each list shows only the areas inside what you picked above it, and localities are suggested only inside the deepest areas you picked. These choices only narrow the search; each locality you pick becomes a pin.</p>
            <div class="alert alert-light border small py-2 d-none" id="audPinAreaNote"></div>
            <div class="row g-2 mb-2">
                <div class="col-md-4 position-relative">
                    <label class="form-label small" for="audPinInput-state">1. States</label>
                    <input type="search" class="form-control js-area-input" id="audPinInput-state" data-level="state" maxlength="80" placeholder="Type to filter, e.g. Maharashtra" autocomplete="off">
                    <div class="list-group position-absolute shadow-sm d-none js-place-list" id="audPinList-state" style="z-index:1001;max-height:260px;overflow:auto"></div>
                    <div class="mt-1" id="audPinChips-state"></div>
                </div>
                <div class="col-md-4 position-relative">
                    <label class="form-label small" for="audPinInput-district">2. Districts</label>
                    <input type="search" class="form-control js-area-input" id="audPinInput-district" data-level="district" maxlength="80" placeholder="Pick a state first" autocomplete="off">
                    <div class="list-group position-absolute shadow-sm d-none js-place-list" id="audPinList-district" style="z-index:1001;max-height:260px;overflow:auto"></div>
                    <div class="mt-1" id="audPinChips-district"></div>
                </div>
                <div class="col-md-4 position-relative">
                    <label class="form-label small" for="audPinInput-tahsil">3. Tahsils / talukas</label>
                    <input type="search" class="form-control js-area-input" id="audPinInput-tahsil" data-level="tahsil" maxlength="80" placeholder="Pick a district first" autocomplete="off">
                    <div class="list-group position-absolute shadow-sm d-none js-place-list" id="audPinList-tahsil" style="z-index:1001;max-height:260px;overflow:auto"></div>
                    <div class="mt-1" id="audPinChips-tahsil"></div>
                </div>
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-md-5 position-relative">
                    <label class="form-label small" for="audPinQuery">4. Localities (each pick adds a pin)</label>
                    <div class="input-group">
                        <input type="search" class="form-control js-place-input" id="audPinQuery" maxlength="150" placeholder="Type and pick, e.g. Hadapsar, Wakad" autocomplete="off">
                        <button type="button" class="btn btn-outline-secondary" id="audPinFind">Find</button>
                    </div>
                    <div class="list-group position-absolute shadow-sm d-none js-place-list" id="audPinResults" style="z-index:1000;max-height:240px;overflow:auto"></div>
                </div>
                <div class="col-md-3">
                    <label class="form-label small" for="audPinName">Area name</label>
                    <input type="text" class="form-control" id="audPinName" maxlength="120" placeholder="e.g. Magarpatta 3 km">
                </div>
                <div class="col-md-2">
                    <label class="form-label small" for="audPinRadius">Radius: <strong id="audPinRadiusText">5 km</strong></label>
                    <input type="range" class="form-range" id="audPinRadius" min="1" max="80" step="1" value="5">
                </div>
                <div class="col-md-2"><button type="button" class="btn btn-wa w-100" id="audPinAdd" disabled>Add area</button></div>
            </div>
            <div id="audPinMap" class="mt-2 rounded border" style="height:320px"></div>
            <p class="small text-muted mt-2 mb-0">Find a place or click on the map to drop the pin, drag it to adjust, then set the radius and click <strong>Add area</strong>. Suggestions appear as you type (Photon, OpenStreetMap data); Find runs a full search. Meta targets a pin with a 1 to 80 km radius, so a street or society is targeted by its pin and radius. Pins that overlap each other or another selected location can be refused by Meta; keep areas apart.</p>
        </div>

        <hr>
        <h3 class="h6">Demographics</h3>
        <div class="row g-3">
            <div class="col-md-2"><label class="form-label">Age from</label><select class="form-select" id="audAgeMin"><?php for ($i = 18; $i <= 65; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?></select></div>
            <div class="col-md-2"><label class="form-label">Age to</label><select class="form-select" id="audAgeMax"><?php for ($i = 18; $i <= 65; $i++): ?><option value="<?= $i ?>" <?= $i === 65 ? 'selected' : '' ?>><?= $i === 65 ? '65+' : $i ?></option><?php endfor; ?></select></div>
            <div class="col-md-2"><label class="form-label">Gender</label><select class="form-select" id="audGender"><option value="all">All</option><option value="female">Women</option><option value="male">Men</option></select></div>
            <div class="col-md-6 position-relative">
                <label class="form-label">Languages</label>
                <input type="search" class="form-control js-aud-search" data-type="locale" data-target="locales" placeholder="e.g. Marathi" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="locales"></div>
            </div>
        </div>

        <hr>
        <h3 class="h6">Detailed targeting</h3>
        <p class="small text-muted mb-2">Choose who the ad is for: their interests, behaviours, job title, employer or industry. Only options Meta returns can be added. Not sure what to type? Click an idea:</p>
        <div class="d-flex flex-wrap gap-1 mb-3" id="audIdeas">
            <button type="button" class="btn btn-outline-secondary btn-sm js-aud-idea" data-search="industry" data-q="" data-tip="IT / software people: pick the IT industry from the list, then add job titles like Software Engineer.">IT / software</button>
            <button type="button" class="btn btn-outline-secondary btn-sm js-aud-idea" data-search="work_position" data-q="Business Owner" data-tip="Business owners: job title Business Owner, plus interests like Entrepreneurship or Small business.">Business owners</button>
            <button type="button" class="btn btn-outline-secondary btn-sm js-aud-idea" data-search="interest" data-q="Entrepreneurship" data-tip="Entrepreneurs and start-up people.">Entrepreneurs</button>
            <button type="button" class="btn btn-outline-secondary btn-sm js-aud-idea" data-search="work_position" data-q="Doctor" data-tip="Doctors and medical staff by job title.">Doctors</button>
            <button type="button" class="btn btn-outline-secondary btn-sm js-aud-idea" data-search="interest" data-q="Real estate" data-tip="People interested in buying property.">Property buyers</button>
            <button type="button" class="btn btn-outline-secondary btn-sm js-aud-idea" data-search="interest" data-q="Politics" data-tip="People following politics and news. Meta shows only the options it still allows. If the ad itself is about politics, elections or social issues, set Special ad category to 'Social issues, elections or politics' (Meta needs the advertiser to be authorised).">Politics followers</button>
            <button type="button" class="btn btn-outline-secondary btn-sm js-aud-idea" data-search="interest" data-q="Online shopping" data-tip="People who often buy online.">Online shoppers</button>
        </div>
        <div class="alert alert-light border small d-none" id="audIdeaTip"></div>
        <div class="row g-3">
            <div class="col-md-4 position-relative">
                <label class="form-label">Interests</label>
                <input type="search" class="form-control js-aud-search" data-type="interest" data-target="interests" placeholder="e.g. Real estate" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="interests"></div>
            </div>
            <div class="col-md-4 position-relative">
                <label class="form-label">Behaviors</label>
                <input type="search" class="form-control js-aud-search" data-type="behavior" data-target="behaviors" placeholder="e.g. Frequent travellers" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="behaviors"></div>
            </div>
            <div class="col-md-4 d-none js-aud-excluded">
                <label class="form-label">Excluded interests</label>
                <div class="js-aud-chips" data-list="exclude_interests"></div>
                <div class="form-text text-danger">Meta no longer allows excluding interests. Remove these before saving.</div>
            </div>
            <div class="col-md-4 position-relative">
                <label class="form-label">Job titles</label>
                <input type="search" class="form-control js-aud-search" data-type="work_position" data-target="work_positions" placeholder="e.g. Software Engineer, Business Owner" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="work_positions"></div>
            </div>
            <div class="col-md-4 position-relative">
                <label class="form-label">Employers</label>
                <input type="search" class="form-control js-aud-search" data-type="work_employer" data-target="work_employers" placeholder="e.g. Infosys, TCS" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="work_employers"></div>
            </div>
            <div class="col-md-4 position-relative">
                <label class="form-label">Industries</label>
                <input type="search" class="form-control js-aud-search" data-type="industry" data-target="industries" placeholder="e.g. IT, Healthcare, Business" autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm d-none js-aud-results" style="z-index:20;max-height:260px;overflow:auto"></div>
                <div class="mt-2 js-aud-chips" data-list="industries"></div>
            </div>
        </div>
        <p class="small text-muted mt-2 mb-0">People who match <strong>any</strong> selected interest, behaviour, job title, employer or industry can see the ad, inside the chosen locations and age. Job title and employer come from what people write on their profile, so these groups are smaller. Housing, employment and credit ads cannot use job title, employer or industry.</p>

        <div class="d-flex gap-2 justify-content-end mt-4">
            <button type="button" class="btn btn-outline-secondary" id="audCancel">Cancel</button>
            <?php if ($canManage): ?><button type="button" class="btn btn-wa" id="audSave">Save audience</button><?php endif; ?>
        </div>
    </div>
</div>

<script type="application/json" id="audKinds"><?= json_encode($kindLabels) ?></script>
</div>
<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="<?= asset_url('assets/js/ads-audiences.js') ?>"></script>
<?= $this->endSection() ?>
