@extends('layouts.admin')

@section('title', 'Edit Classroom - ' . $classroom->name)
@section('header_title', 'Edit Classroom')

@section('content')
    @include('admin.classrooms._form', [
        'mode' => 'edit',
        'classroom' => $classroom,
        'priorityMentorId' => $priorityMentorId,
    ])
@endsection
