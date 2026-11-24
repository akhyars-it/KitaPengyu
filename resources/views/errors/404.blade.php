@extends('errors.layout')

@section('title', 'Page not found')
@section('code_label', 'Error 404')
@section('heading', 'Page not found')
@section('helper', 'That page does not exist, or it may have moved.')

@section('actions')
    <a href="/" class="btn btn-primary">Back to Rumah</a>
@endsection
