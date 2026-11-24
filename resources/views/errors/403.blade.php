@extends('errors.layout')

@section('title', 'Access restricted')
@section('code_label', 'Error 403')
@section('heading', 'Access restricted')
@section('helper', 'You do not have permission to view this page in your household.')

@section('actions')
    <a href="/" class="btn btn-primary">Back to Rumah</a>
@endsection
