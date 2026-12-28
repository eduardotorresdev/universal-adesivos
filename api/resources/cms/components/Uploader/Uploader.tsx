import api from "@cms/api";
import { Spinner } from "@components";
import { faImage, faTimes } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { ChangeEvent, ReactNode, useEffect, useRef, useState } from "react";
import { UseFormRegister, UseFormSetValue } from "react-hook-form";
import { toast } from "react-toastify";
import Swal from "sweetalert2";
import "./Uploader.sass";

interface UploaderProps {
    id?: number;
    name: string;
    aspectRatio: number;
    maxWidth?: number;
    register?: UseFormRegister<any>;
    onUpload?: Function;
    /** Chamado com a foto já salva ({ id, url, ... }), para quem quer mostrá-la fora do Uploader. */
    onUploaded?: (foto: any) => void;
    onRemove?: Function;
    imageUrl?: string | null;
    setValue: UseFormSetValue<any>;
    children?: ReactNode;
    options: {
        namespace?: string;
        width: number;
        height: number;
        thumb?: {
            width: number;
            height: number;
        };
        style?: "fit" | "fill";
    };
    errorMessage?: string;
}

const toSupportedImage = async (file: File): Promise<File> => {
    if (file.type === "image/jpeg" || file.type === "image/png") return file;

    const bitmap = await createImageBitmap(file);
    const canvas = document.createElement("canvas");
    // Lado maior até 2000 px (o maior destino do servidor tem 885): foto de câmera também cabe nos 5 MB.
    const escala = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
    canvas.width = Math.round(bitmap.width * escala);
    canvas.height = Math.round(bitmap.height * escala);
    // JPEG, não PNG: o PNG de uma foto passa dos 5 MB do servidor. A transparência ganha o mesmo fundo
    // que o FotosController usa (sem isso o JPEG a deixaria preta).
    const contexto = canvas.getContext("2d");
    if (contexto) {
        contexto.fillStyle = "#F2F2F2";
        contexto.fillRect(0, 0, canvas.width, canvas.height);
        contexto.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    }
    bitmap.close();

    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, "image/jpeg", 0.92)
    );
    if (!blob) throw new Error("Não foi possível converter a imagem");

    return new File([blob], file.name.replace(/\.\w+$/, "") + ".jpg", {
        type: "image/jpeg",
    });
};

export const Uploader = ({
    id = 0,
    name,
    aspectRatio,
    maxWidth,
    register,
    options,
    errorMessage,
    setValue,
    children,
    onRemove,
    imageUrl = null,
    onUpload,
    onUploaded,
}: UploaderProps) => {
    const fileRef = useRef<HTMLInputElement | null>(null);
    const idRef = useRef<number>(id);
    const [loading, setLoading] = useState(false);
    const [image, setImage] = useState<any>(null);

    const openFile = () => {
        fileRef.current?.click();
    };

    useEffect(() => {
        setImage(imageUrl);
        idRef.current = id;
    }, [imageUrl]);

    const previewImage = function (e: ChangeEvent<HTMLInputElement>) {
        const element = e.target;

        if (!element.files) return;

        const file = element.files[0];

        const fileReader = new FileReader();
        fileReader.readAsDataURL(file);
        fileReader.onload = function () {
            setImage(fileReader.result);
            upload();
        };
    };

    const upload = async () => {
        const files = fileRef.current?.files;

        if (!files || files.length === 0) return;

        setLoading(true);
        onUpload && onUpload();
        try {
            const data = new FormData();
            data.append("foto", await toSupportedImage(files[0]));
            data.append("width", options.width.toString());
            data.append("height", options.height.toString());

            if (options.namespace) data.append("namespace", options.namespace);

            const thumb = options.thumb;
            if (thumb) {
                const width = thumb.width.toString();
                const height = thumb.height.toString();
                data.append("width_thumb", width);
                data.append("height_thumb", height);
            }

            if (options.style) data.append("style", options.style);

            const response = await api.post("fotos", data);
            setValue(name, response.data.id);
            idRef.current = response.data.id;
            onUploaded && onUploaded(response.data);
        } catch (e: any) {
            console.log(e);
            if (fileRef.current) fileRef.current.value = "";
            setImage(null);
            toast.error(
                e.response?.data?.message || "Ocorreu um erro ao enviar a imagem"
            );
        } finally {
            setLoading(false);
        }
    };

    const remove = async () => {
        await Swal.fire({
            title: "Você deseja remover a imagem?",
            icon: "info",
            showCancelButton: true,
            confirmButtonText: "Sim, remover imagem",
            cancelButtonText: "Não",
            cancelButtonColor: "#aaa",
        }).then(async (result) => {
            if (result.isConfirmed) {
                setLoading(true);

                try {
                    const id = idRef.current;
                    await api.delete(`fotos/${id}`);
                    setImage(null);
                    toast.success("Imagem removida com sucesso");
                } catch (e: any) {
                    console.log(e);
                    toast.error(
                        e.response.data?.message ||
                            "Ocorre um erro ao remover a imagem"
                    );
                } finally {
                    setLoading(false);
                    onRemove && onRemove();
                }
            }
        });
    };

    return (
        <div
            className={`uploader ${loading && "uploader--loading"}
                ${image ? "uploader--active" : ""}
                ${options.style ? `uploader--${options.style}` : ""}
                `}
        >
            <div
                className="uploader__content"
                style={{
                    maxWidth: maxWidth ? `${maxWidth}px` : "none",
                    paddingTop: `${(1 / aspectRatio) * (maxWidth || 100)}${
                        maxWidth ? "px" : "%"
                    }`,
                }}
            >
                {image && (
                    <button
                        type="button"
                        className="uploader__remove"
                        onClick={remove}
                    >
                        <FontAwesomeIcon icon={faTimes} />
                    </button>
                )}
                <input
                    type="hidden"
                    {...(register ? register(name) : {})}
                    name={name}
                    defaultValue={0}
                />
                <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp,image/avif,.avif"
                    ref={fileRef}
                    onChange={(e) => previewImage(e)}
                    className="uploader__input"
                />
                <div className="uploader__wrap" onClick={openFile}>
                    <div className="uploader__media">
                        {image && (
                            <img src={image} alt="" className="uploader__img" />
                        )}
                    </div>
                    <div className="uploader__info">
                        <FontAwesomeIcon
                            icon={faImage}
                            className="uploader__icon"
                        />
                        <span className="uploader__label">
                            Selecione a imagem que você deseja enviar
                        </span>
                    </div>
                    <Spinner className="uploader__spinner" />
                </div>
                <span className="uploader__error">{errorMessage}</span>
            </div>
            <span className="uploader__helper">{children}</span>
        </div>
    );
};
