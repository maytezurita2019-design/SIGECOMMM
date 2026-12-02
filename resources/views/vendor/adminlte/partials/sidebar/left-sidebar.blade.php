@inject('layoutHelper', 'JeroenNoten\LaravelAdminLte\Helpers\LayoutHelper')
@inject('sidebarItemHelper', 'JeroenNoten\LaravelAdminLte\Helpers\SidebarItemHelper')
@php
 $sidebarMenuId='adminlte-sidebar-menu';
 $sidebarMenu=$adminlte->menu('sidebar');
 $sidebarSearchItems=array_filter($sidebarMenu,fn($item)=>$sidebarItemHelper->isSearch($item));
 $sidebarMenuItems=array_filter($sidebarMenu,fn($item)=>!$sidebarItemHelper->isSearch($item));
@endphp
<aside class="{{ $layoutHelper->makeSidebarWrapperClasses() }}" {!! $layoutHelper->makeSidebarData() !!}>
@if(config('adminlte.logo_img_xl'))
 @include('adminlte::partials.common.brand-logo-xl')
@else
 @include('adminlte::partials.common.brand-logo-xs')
@endif
@foreach($sidebarSearchItems as $item)
 @include('adminlte::partials.sidebar.menu-item')
@endforeach
<div class="sidebar-wrapper"><nav id="navigation" aria-label="{{ config('adminlte.sidebar_nav_aria_label') ?: __('adminlte::adminlte.main_navigation') }}" class="mt-2">
<ul class="{{ $layoutHelper->makeSidebarNavClasses() }}" id="{{ $sidebarMenuId }}" data-lte-toggle="treeview" {!! $layoutHelper->makeSidebarNavData() !!}>
@can('es-conductor')
 @include('conductores.partials.accesos',['sidebar'=>true])
@else
 @each('adminlte::partials.sidebar.menu-item', $sidebarMenuItems, 'item')
@endcan
</ul></nav></div>
</aside>
