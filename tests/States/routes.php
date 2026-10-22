
// State captures (companion repo, tests/States): one page per state.
foreach (['variants', 'across-board', 'capped-board', 'withheld', 'fault', 'clipped', 'many-board', 'rows', 'form', 'quiet'] as $state) {
    Route::view('/states/'.explode('-', $state)[0], 'state-page', ['component' => 'states.'.$state]);
}
