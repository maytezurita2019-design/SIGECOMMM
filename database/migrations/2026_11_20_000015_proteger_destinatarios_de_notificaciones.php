<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION public.sigecom_validar_usuario_notificado() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.notifiable_type = $tipo$App\Models\Usuario$tipo$ THEN
                    PERFORM 1 FROM public.usuarios WHERE id = NEW.notifiable_id FOR KEY SHARE;
                    IF NOT FOUND THEN
                        RAISE EXCEPTION 'El destinatario de la notificación no existe' USING ERRCODE = '23503';
                    END IF;
                END IF;
                RETURN NEW;
            END;
            $$;

            CREATE FUNCTION public.sigecom_conservar_usuario_notificado() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM public.notifications
                    WHERE notifiable_type = $tipo$App\Models\Usuario$tipo$ AND notifiable_id = OLD.id
                ) THEN
                    RAISE EXCEPTION 'El usuario tiene notificaciones históricas; puede desactivar su acceso'
                        USING ERRCODE = '23503';
                END IF;
                RETURN NULL;
            END;
            $$;

            CREATE TRIGGER sigecom_validar_usuario_notificado
                BEFORE INSERT OR UPDATE OF notifiable_type, notifiable_id ON public.notifications
                FOR EACH ROW EXECUTE FUNCTION public.sigecom_validar_usuario_notificado();
            CREATE TRIGGER sigecom_conservar_usuario_notificado
                AFTER DELETE ON public.usuarios
                FOR EACH ROW EXECUTE FUNCTION public.sigecom_conservar_usuario_notificado();
            CREATE TRIGGER sigecom_conservar_id_usuario_notificado
                AFTER UPDATE OF id ON public.usuarios
                FOR EACH ROW WHEN (OLD.id IS DISTINCT FROM NEW.id)
                EXECUTE FUNCTION public.sigecom_conservar_usuario_notificado();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER sigecom_conservar_id_usuario_notificado ON public.usuarios;
            DROP TRIGGER sigecom_conservar_usuario_notificado ON public.usuarios;
            DROP TRIGGER sigecom_validar_usuario_notificado ON public.notifications;
            DROP FUNCTION public.sigecom_conservar_usuario_notificado();
            DROP FUNCTION public.sigecom_validar_usuario_notificado();
            SQL);
    }
};
