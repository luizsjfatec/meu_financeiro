-- Normaliza classificações em um campo: categoria_id aceita tanto a raiz
-- quanto a subcategoria; categorias.parent_id recupera a hierarquia.
-- Se 006 já foi aplicada numa instalação em andamento, preserva o nível
-- mais específico que estava em subcategoria_id antes de remover a coluna.
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'lancamentos' AND column_name = 'subcategoria_id'
    ) THEN
        EXECUTE 'UPDATE lancamentos SET categoria_id = subcategoria_id WHERE subcategoria_id IS NOT NULL';
        ALTER TABLE lancamentos DROP COLUMN subcategoria_id;
    END IF;
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = current_schema() AND table_name = 'eventos_cartao' AND column_name = 'subcategoria_id'
    ) THEN
        EXECUTE 'UPDATE eventos_cartao SET categoria_id = subcategoria_id WHERE subcategoria_id IS NOT NULL';
        ALTER TABLE eventos_cartao DROP COLUMN subcategoria_id;
    END IF;
END $$;
