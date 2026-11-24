@extends('errors.layout')

@section('title', 'Something went wrong')
@section('code_label', 'Error 500')
@section('heading', 'Something went wrong')
@section('helper', 'Rumah hit an unexpected error. Please try again in a moment.')

@section('actions')
    <a href="/" class="btn btn-primary">Back to Rumah</a>
@endsection
