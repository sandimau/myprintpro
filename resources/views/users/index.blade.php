@extends('layouts.app')

@section('title')
    User List
@endsection

@section('content')
    <div class="bg-light rounded">
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title mb-0">Users</h5>
                    </div>
                    @can('user_create')
                        <a href="{{ route('users.create') }}" class="btn btn-primary">Add user</a>
                    @endcan
                </div>
            </div>
            <div class="card-body">
                @include('layouts.includes.messages')
                <div id="password-success" class="alert alert-success d-none" role="status"></div>
                <div class="table-responsive">
                    <table class="table table-striped" id="myTable">
                        <thead>
                            <tr>
                                <th scope="col">No</th>
                                <th scope="col">Name</th>
                                <th scope="col">Email</th>
                                <th scope="col">Roles</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($users as $user)
                                <tr>
                                    <td>{{ $loop->iteration }}</td>
                                    <td>{{ $user->name }}</td>
                                    <td>{{ $user->email }}</td>
                                    <td>
                                        @forelse ($user->roles as $role)
                                            <span class="badge bg-primary">{{ $role->name }}</span>
                                        @empty
                                            <span class="text-muted">—</span>
                                        @endforelse
                                    </td>
                                    <td>
                                        <div class="d-flex gap-1">
                                            <a href="{{ route('users.edit', $user->id) }}"
                                                class="btn btn-info btn-sm"><i class='bx bxs-edit'></i> Edit</a>
                                            @can('reset-user-password')
                                                <button type="button" class="btn btn-warning btn-sm text-nowrap"
                                                    data-bs-toggle="modal" data-bs-target="#passwordModal"
                                                    data-password-url="{{ route('users.password.update', $user->id) }}"
                                                    data-user-name="{{ $user->name }}" data-user-email="{{ $user->email }}">
                                                    <i class='bx bx-lock-alt'></i> Ganti Password
                                                </button>
                                            @endcan
                                            <form action="{{ route('users.destroy', $user->id) }}" method="post">
                                                @csrf
                                                @method('delete')
                                                <button type="submit" onclick="return confirm('Are you sure?')"
                                                    class="btn btn-danger btn-sm"><i class='bx bxs-trash'></i> Delete</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    @can('reset-user-password')
        <div class="modal fade" id="passwordModal" tabindex="-1" aria-labelledby="passwordModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" id="password-form" method="post">
                    @csrf
                    @method('patch')
                    <div class="modal-header">
                        <h5 class="modal-title" id="passwordModalLabel">Ganti Password User</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <div id="password-user-name" class="fw-semibold"></div>
                            <div id="password-user-email" class="text-muted"></div>
                        </div>
                        <div id="password-errors" class="alert alert-danger d-none" role="alert"></div>
                        <div class="mb-3">
                            <label for="user-password" class="form-label">Password baru</label>
                            <input type="password" id="user-password" name="password" class="form-control"
                                minlength="6" autocomplete="new-password" required aria-describedby="password-help">
                            <div id="password-help" class="form-text">Minimal 6 karakter.</div>
                        </div>
                        <div class="mb-3">
                            <label for="user-password-confirmation" class="form-label">Konfirmasi password</label>
                            <input type="password" id="user-password-confirmation" name="password_confirmation"
                                class="form-control" minlength="6" autocomplete="new-password" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary" id="password-submit">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    @endcan
@endsection

@push('after-scripts')
    <script>
        new DataTable('#myTable', {
            pageLength: 10,
            order: [[0, 'asc']],
            columnDefs: [
                { orderable: false, targets: 4 },
            ],
        });

        const passwordModal = document.getElementById('passwordModal');
        if (passwordModal) {
            const form = document.getElementById('password-form');
            const errors = document.getElementById('password-errors');
            const success = document.getElementById('password-success');
            const submit = document.getElementById('password-submit');
            let saving = false;

            passwordModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                form.reset();
                errors.classList.add('d-none');
                form.action = button.dataset.passwordUrl;
                document.getElementById('password-user-name').textContent = button.dataset.userName;
                document.getElementById('password-user-email').textContent = button.dataset.userEmail;
            });
            passwordModal.addEventListener('shown.bs.modal', function () {
                document.getElementById('user-password').focus();
            });
            passwordModal.addEventListener('hide.bs.modal', function (event) {
                if (saving) event.preventDefault();
            });
            passwordModal.addEventListener('hidden.bs.modal', function () {
                form.reset();
            });

            form.addEventListener('submit', async function (event) {
                event.preventDefault();
                if (saving) return;
                saving = true;
                submit.disabled = true;
                submit.textContent = 'Menyimpan...';
                errors.classList.add('d-none');
                success.classList.add('d-none');

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form),
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        const messages = data.errors ? Object.values(data.errors).flat() : [data.message || 'Password gagal diganti.'];
                        errors.textContent = messages.join(' ');
                        errors.classList.remove('d-none');
                        return;
                    }

                    saving = false;
                    bootstrap.Modal.getInstance(passwordModal).hide();
                    success.textContent = data.message;
                    success.classList.remove('d-none');
                } catch (error) {
                    errors.textContent = 'Tidak dapat memproses permintaan. Muat ulang halaman dan coba kembali.';
                    errors.classList.remove('d-none');
                } finally {
                    saving = false;
                    submit.disabled = false;
                    submit.textContent = 'Simpan';
                }
            });
        }
    </script>
@endpush
