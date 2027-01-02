<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'auth.login')->name('home');
Route::view('/login', 'auth.login')->name('login');
Route::view('/register', 'auth.register')->name('register');

Route::view('/dashboard', 'pages.dashboard')->name('dashboard');
Route::view('/stocks', 'pages.stocks')->name('stocks');
Route::view('/buyers', 'pages.buyers')->name('buyers');
Route::view('/matches', 'pages.matches')->name('matches');
Route::view('/agent', 'pages.agent')->name('agent');
Route::view('/offers', 'pages.offers')->name('offers');
Route::view('/transactions', 'pages.transactions')->name('transactions');
