@extends('errors.layout')

@section('title', 'Session expired')
@section('code_label', 'Error 419')
@section('heading', 'Session expired')
@section('helper', 'Your session timed out for security. Refresh and try again.')

@section('actions')
    <a href="/" class="btn btn-primary">Back to Rumah</a>
    <a href="javascript:window.location.reload()" class="btn btn-secondary">Refresh page</a>
@endsection
