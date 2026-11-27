@extends('admin.layouts.admin')

@section('title', 'Новый почтовый ящик')
@section('content')
    <div class="admin-message-heading">
        <div>
            <p class="admin-kicker">Корпоративная почта</p>
            <h1 class="text-3xl font-semibold">Новый ящик</h1>
            <p class="admin-page-description">Ящик будет создан в Zoho Mail и сразу готов к работе. Сообщите сотруднику адрес и пароль.</p>
        </div>
        <a class="admin-action-button" href="{{ route('admin.mail.index') }}">← К списку</a>
    </div>

    <form method="POST" action="{{ route('admin.mail.store') }}" autocomplete="off">
        @csrf
        <fieldset>
            <div class="grid md:grid-cols-2">
                <label>Адрес
                    <div class="admin-mail-address">
                        <input type="text" name="local_part" value="{{ old('local_part') }}" required maxlength="64" pattern="[A-Za-z0-9][A-Za-z0-9._-]*" placeholder="ivan.petrov">
                        <span>{{ '@'.$domain }}</span>
                    </div>
                    <span class="admin-field-help">Латиница, цифры, точка, дефис.</span>
                </label>
                <label>Отображаемое имя
                    <input type="text" name="display_name" value="{{ old('display_name') }}" required maxlength="120" placeholder="Иван Петров">
                    <span class="admin-field-help">Так получатели увидят отправителя.</span>
                </label>
                <label>Имя
                    <input type="text" name="first_name" value="{{ old('first_name') }}" maxlength="60">
                </label>
                <label>Фамилия
                    <input type="text" name="last_name" value="{{ old('last_name') }}" maxlength="60">
                </label>
                <label>Роль в Zoho
                    <select name="role">
                        <option value="member" @selected(old('role', 'member') === 'member')>Сотрудник</option>
                        <option value="admin" @selected(old('role') === 'admin')>Администратор</option>
                    </select>
                </label>
                <label>Пароль
                    <input type="text" name="password" value="{{ old('password', $suggestedPassword) }}" required minlength="10" autocomplete="new-password">
                    <span class="admin-field-help">Минимум 10 символов, буквы и цифры. Пароль предложен автоматически — его можно изменить.</span>
                </label>
            </div>
        </fieldset>
        <button type="submit">Создать ящик</button>
    </form>
@endsection
