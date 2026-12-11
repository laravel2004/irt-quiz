@extends('layouts.admin')

@section('title', 'Tambah Classroom')
@section('header_title', 'Tambah Classroom Baru')

@section('content')
    @include('admin.classrooms._form', [
        'mode' => 'create',
        'classroom' => null,
        'priorityMentorId' => null,
    ])
@endsection
